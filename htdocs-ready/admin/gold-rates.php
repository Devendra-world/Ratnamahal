<?php
$requiredRoles = ['super_admin', 'manager'];
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $act = (string) ($_POST['act'] ?? 'publish_manual');

    if ($act === 'save_sync_mode') {
        $mode = ($_POST['gold_rate_mode'] ?? 'live_online') === 'manual' ? 'manual' : 'live_online';
        $premiumPct = max(-25.0, min(50.0, (float) ($_POST['gold_rate_premium_percent'] ?? 0)));
        upsertSiteSetting('gold_rate_mode', $mode);
        upsertSiteSetting('gold_rate_premium_percent', number_format($premiumPct, 2, '.', ''));

        if ($mode === 'live_online') {
            $sync = syncOnlineGoldRatesToDb(true);
            logAdminAction((int) $admin['id'], 'GOLD_RATE_MODE', "Enabled live online gold sync (adj {$premiumPct}%)");
            if (!empty($sync['server_sync_ok'])) {
                setFlash('success', 'Live Online Gold Rate auto-sync enabled and synced with current spot bullion price.');
            } else {
                setFlash('success', 'Live Online Gold Rate mode enabled on storefront. Server outbound HTTP is restricted on this host, so storefront browsers will fetch live spot prices directly every 30 seconds.');
            }
        } else {
            upsertSiteSetting('gold_rate_source', 'Manual Showroom Entry');
            logAdminAction((int) $admin['id'], 'GOLD_RATE_MODE', 'Switched gold reference strip to Manual Admin mode');
            setFlash('success', 'Switched to Manual Admin Gold Rates mode.');
        }
        header('Location: gold-rates.php');
        exit;
    }

    if ($act === 'sync_now') {
        $premiumPct = max(-25.0, min(50.0, (float) ($_POST['gold_rate_premium_percent'] ?? getSetting('gold_rate_premium_percent', '0'))));
        upsertSiteSetting('gold_rate_mode', 'live_online');
        upsertSiteSetting('gold_rate_premium_percent', number_format($premiumPct, 2, '.', ''));
        $sync = syncOnlineGoldRatesToDb(true);
        if (!empty($sync['server_sync_ok']) && !empty($sync['rates'])) {
            logAdminAction((int) $admin['id'], 'GOLD_RATE_LIVE_SYNC', 'Synced online XAU/INR rates (24K: ₹' . $sync['rates']['24K'] . '/g)');
            setFlash('success', 'Live online gold rates synced! 24K: ' . formatINR($sync['rates']['24K']) . '/g · 22K: ' . formatINR($sync['rates']['22K']) . '/g.');
        } else {
            setFlash('error', 'Server could not reach external gold feed directly. Use "Fetch Live Online Price to Form" below and click Publish Manual Gold Rates, or keep Live Online mode active so customer browsers update directly.');
        }
        header('Location: gold-rates.php');
        exit;
    }

    if ($act === 'delete_rate') {
        $rid = (int) ($_POST['rate_id'] ?? 0);
        if ($rid > 0) {
            $rStmt = $pdo->prepare('SELECT id, purity, rate_per_gram, effective_at FROM gold_rates WHERE id = ? LIMIT 1');
            $rStmt->execute([$rid]);
            $rRow = $rStmt->fetch();
            if (!$rRow) {
                setFlash('warning', 'Gold rate entry was already removed.');
            } else {
                $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM gold_rates WHERE purity = ?');
                $cntStmt->execute([$rRow['purity']]);
                $purCount = (int) $cntStmt->fetchColumn();

                $latestStmt = $pdo->prepare('SELECT id FROM gold_rates WHERE purity = ? ORDER BY effective_at DESC, id DESC LIMIT 1');
                $latestStmt->execute([$rRow['purity']]);
                $latestIdForPurity = (int) $latestStmt->fetchColumn();

                if ($purCount <= 1 || $latestIdForPurity === (int) $rRow['id']) {
                    setFlash('error', "Cannot delete the active latest {$rRow['purity']} gold rate entry. Publish a replacement {$rRow['purity']} rate first, then delete the superseded entry if needed.");
                } else {
                    $pdo->prepare('DELETE FROM gold_rates WHERE id = ?')->execute([$rid]);
                    logAdminAction((int) $admin['id'], 'GOLD_RATE_DELETE', "Deleted superseded {$rRow['purity']} gold rate #{$rid} (₹{$rRow['rate_per_gram']}/g)");
                    setFlash('success', "Removed old {$rRow['purity']} gold rate entry.");
                }
            }
        }
        header('Location: gold-rates.php');
        exit;
    }

    // Default: Manual admin rate publishing
    $effectiveAt = str_replace('T', ' ', (string) ($_POST['effective_at'] ?? date('Y-m-d H:i:s')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $effectiveAt)) {
        $effectiveAt = date('Y-m-d H:i:s');
    } elseif (strlen($effectiveAt) === 16) {
        $effectiveAt .= ':00';
    }
    $notes = trim((string) ($_POST['notes'] ?? ''));
    if ($notes === '') {
        $notes = 'Manual showroom rate update';
    }

    $ins = $pdo->prepare('INSERT INTO gold_rates (purity, rate_per_gram, effective_at, updated_by_admin_id, notes) VALUES (?, ?, ?, ?, ?)');
    $updatedAny = false;
    foreach (['24K', '22K', '20K', '18K'] as $pur) {
        $val = (float) ($_POST['rate_' . $pur] ?? 0);
        if ($val > 0) {
            $ins->execute([$pur, round($val, 2), $effectiveAt, (int) $admin['id'], $notes]);
            $updatedAny = true;
        }
    }

    if ($updatedAny) {
        upsertSiteSetting('gold_rate_mode', 'manual');
        upsertSiteSetting('gold_rate_source', 'Manual Showroom Entry');
        logAdminAction((int) $admin['id'], 'GOLD_RATE_UPDATE', 'Published manual gold rates (18K–24K)');
        setFlash('success', 'Manual gold rates published. Storefront Daily Reference switched to Manual mode so your entered rates stay displayed.');
    } else {
        setFlash('error', 'Please enter valid positive gold rates.');
    }
    header('Location: gold-rates.php');
    exit;
}

$cfg = getGoldRateSettings();
$latest = getLatestGoldRates();
$rateMap = [];
foreach ($latest as $r) $rateMap[$r['purity']] = $r['rate_per_gram'];
$history = $pdo->query('SELECT * FROM gold_rates ORDER BY id DESC LIMIT 30')->fetchAll();
$latestIdByPurity = [];
foreach ($pdo->query('SELECT purity, id FROM gold_rates ORDER BY effective_at DESC, id DESC')->fetchAll() as $lr) {
    if (!isset($latestIdByPurity[$lr['purity']])) {
        $latestIdByPurity[$lr['purity']] = (int) $lr['id'];
    }
}

$adminTitle = 'Internal Gold Rate Management';
include __DIR__ . '/includes/admin-header.php';
?>
<div class="admin-panel">
  <h3 style="margin:0 0 8px;">Internal Bullion Reference &amp; Auto-Sync (Admin Only)</h3>
  <p style="font-size:13px; color:#6C5D57; margin:0 0 16px;">
    These gold rates are kept <strong>private for internal business calculations and preparing customer quotes</strong>. Public gold-rate displays are hidden from storefront shoppers under Made-to-Order Gold mode.
  </p>
  <form method="post" style="display:flex; flex-wrap:wrap; gap:14px; align-items:end;">
    <?= csrfField() ?>
    <input type="hidden" name="act" value="save_sync_mode">
    <div style="min-width:240px;">
      <label style="display:block; font-size:12px; font-weight:600; margin-bottom:4px;">Reference Mode</label>
      <select name="gold_rate_mode" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
        <option value="live_online" <?= $cfg['mode'] === 'live_online' ? 'selected' : '' ?>>Live Online Auto-Sync (Every 30s)</option>
        <option value="manual" <?= $cfg['mode'] === 'manual' ? 'selected' : '' ?>>Manual Showroom Rates Only</option>
      </select>
    </div>
    <div style="width:220px;">
      <label style="display:block; font-size:12px; font-weight:600; margin-bottom:4px;">Market / Duty Adjustment (%)</label>
      <input type="number" step="0.1" min="-25" max="50" id="adminPremiumInput" name="gold_rate_premium_percent" value="<?= e((string) $cfg['premium_percent']) ?>" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
    </div>
    <button type="submit" class="btn-adm btn-adm-primary">Save Mode Settings</button>
    <button type="submit" name="act" value="sync_now" class="btn-adm btn-adm-gold">Sync Live Online Rate Now</button>
  </form>
  <div style="margin-top:12px; font-size:12px; color:#6C5D57;">
    Active Mode: <strong><?= $cfg['mode'] === 'live_online' ? 'Live Online Auto-Sync' : 'Manual Admin Writing' ?></strong>
    <?php if ($cfg['last_sync'] !== ''): ?>
      · Last Online Sync: <?= e($cfg['last_sync']) ?>
    <?php endif; ?>
  </div>
</div>

<div class="admin-panel">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:8px;">
    <h3 style="margin:0;">Manual Gold Rate Entry (Per Gram)</h3>
    <button type="button" id="btnFetchLiveAdmin" class="btn-adm btn-adm-outline">Fetch Live Online Price into Form</button>
  </div>
  <p style="font-size:13px; color:#6C5D57; margin:0 0 14px;">Enter custom rates directly or fetch current online rates to preview/adjust before publishing. Publishing manual rates switches the Daily Reference bar to Manual mode until Live Sync is re-enabled.</p>
  <div id="liveFetchStatus" style="display:none; font-size:12px; padding:8px 12px; border-radius:6px; margin-bottom:14px; background:#FAF7F2; border:1px solid #E5C883; color:#4A0E1B;"></div>
  <form method="post" class="form-grid-2">
    <?= csrfField() ?>
    <input type="hidden" name="act" value="publish_manual">
    <div><label>24K Rate / Gram (₹)</label><input type="number" step="0.01" id="inputRate24K" name="rate_24K" value="<?= e((string) ($rateMap['24K'] ?? 7840)) ?>" required style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>22K Rate / Gram (₹)</label><input type="number" step="0.01" id="inputRate22K" name="rate_22K" value="<?= e((string) ($rateMap['22K'] ?? 7190)) ?>" required style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>20K Rate / Gram (₹)</label><input type="number" step="0.01" id="inputRate20K" name="rate_20K" value="<?= e((string) ($rateMap['20K'] ?? 6540)) ?>" required style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>18K Rate / Gram (₹)</label><input type="number" step="0.01" id="inputRate18K" name="rate_18K" value="<?= e((string) ($rateMap['18K'] ?? 5880)) ?>" required style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Effective Date &amp; Time</label><input type="datetime-local" name="effective_at" value="<?= date('Y-m-d\TH:i') ?>" required style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Rate Note</label><input type="text" id="inputRateNotes" name="notes" placeholder="Morning Jaipur Bullion Reference" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><button type="submit" class="btn-adm btn-adm-primary">Publish Manual Gold Rates</button></div>
  </form>
</div>

<div class="admin-panel">
  <h3 style="margin:0 0 12px;">Recent Rate Log</h3>
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr><th>Purity</th><th>Rate / Gram</th><th>Effective At</th><th>Notes</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($history as $h): ?>
          <?php $isLatestForPurity = (($latestIdByPurity[$h['purity']] ?? 0) === (int) $h['id']); ?>
          <tr>
            <td><strong><?= e($h['purity']) ?></strong></td>
            <td style="font-variant-numeric:tabular-nums;"><?= e(formatINR($h['rate_per_gram'])) ?></td>
            <td><?= e($h['effective_at']) ?></td>
            <td><?= e($h['notes']) ?></td>
            <td>
              <?php if ($isLatestForPurity): ?>
                <span style="font-size:11px; color:#1B4D3E; font-weight:600;">Active Latest</span>
              <?php else: ?>
                <form method="post" style="margin:0;" onsubmit="return confirm('Delete this superseded gold rate entry?');">
                  <?= csrfField() ?>
                  <input type="hidden" name="act" value="delete_rate">
                  <input type="hidden" name="rate_id" value="<?= (int) $h['id'] ?>">
                  <button type="submit" class="btn-adm btn-adm-danger-outline btn-adm-sm">Delete</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
(() => {
  const fetchBtn = document.getElementById('btnFetchLiveAdmin');
  const statusEl = document.getElementById('liveFetchStatus');
  if (!fetchBtn) return;

  fetchBtn.addEventListener('click', async () => {
    fetchBtn.disabled = true;
    const origLabel = fetchBtn.textContent;
    fetchBtn.textContent = 'Fetching live price...';
    if (statusEl) {
      statusEl.style.display = 'block';
      statusEl.textContent = 'Contacting live bullion exchange feed...';
    }

    try {
      const premInput = document.getElementById('adminPremiumInput');
      const premPct = Number(premInput ? premInput.value : 0) || 0;
      const mult = Math.max(0.5, 1 + premPct / 100);
      let inrPerOz = 0;

      try {
        const gRes = await fetch('https://api.gold-api.com/price/XAU', { cache: 'no-store' });
        if (gRes.ok) {
          const gJson = await gRes.json();
          const xauUsd = Number(gJson && gJson.price);
          if (xauUsd > 0) {
            const fxRes = await fetch('https://open.er-api.com/v6/latest/USD');
            if (fxRes.ok) {
              const fxJson = await fxRes.json();
              const usdInr = Number(fxJson && fxJson.rates && fxJson.rates.INR);
              if (usdInr > 0) inrPerOz = xauUsd * usdInr;
            }
          }
        }
      } catch (_) {}

      if (inrPerOz <= 0) {
        const cdnRes = await fetch('https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/xau.json', { cache: 'no-store' });
        if (cdnRes.ok) {
          const cdnJson = await cdnRes.json();
          inrPerOz = Number(cdnJson && cdnJson.xau && cdnJson.xau.inr) || 0;
        }
      }

      if (inrPerOz <= 0) throw new Error('Feed unavailable');

      const r24 = Math.round(((inrPerOz / 31.1034768) * mult) * 100) / 100;
      document.getElementById('inputRate24K').value = r24.toFixed(2);
      document.getElementById('inputRate22K').value = (Math.round((r24 * 22 / 24) * 100) / 100).toFixed(2);
      document.getElementById('inputRate20K').value = (Math.round((r24 * 20 / 24) * 100) / 100).toFixed(2);
      document.getElementById('inputRate18K').value = (Math.round((r24 * 18 / 24) * 100) / 100).toFixed(2);
      const notesEl = document.getElementById('inputRateNotes');
      if (notesEl) notesEl.value = 'Live Online XAU/INR Reference' + (premPct ? ` (${premPct > 0 ? '+' : ''}${premPct}% adj)` : '');

      if (statusEl) {
        statusEl.textContent = `Live rate loaded into form (24K: ₹${r24.toFixed(2)}/g). Adjust if needed and click "Publish Manual Gold Rates".`;
      }
    } catch (err) {
      if (statusEl) {
        statusEl.textContent = 'Could not fetch live online gold rate right now. You may enter rates manually below.';
      }
    } finally {
      fetchBtn.disabled = false;
      fetchBtn.textContent = origLabel;
    }
  });
})();
</script>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
