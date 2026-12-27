import { GoldRate } from '../data/jewelleryData';

export type GoldRateMode = 'live_online' | 'manual';

export async function fetchLiveGoldRatesInr(premiumPercent = 0): Promise<GoldRate[] | null> {
  const ozToGram = 31.1034768;
  const mult = Math.max(0.5, 1 + (Number(premiumPercent) || 0) / 100);
  let inrPerOz = 0;

  try {
    const goldRes = await fetch('https://api.gold-api.com/price/XAU', { cache: 'no-store' });
    if (goldRes.ok) {
      const gJson = (await goldRes.json()) as { price?: number };
      const xauUsd = Number(gJson?.price);
      if (xauUsd > 0) {
        let usdInr = 0;
        try {
          const cached = JSON.parse(sessionStorage.getItem('rm_fx_usd_inr') || 'null') as { rate?: number; ts?: number } | null;
          if (cached?.rate && cached.rate > 0 && cached.ts && Date.now() - cached.ts < 1800000) {
            usdInr = Number(cached.rate);
          }
        } catch {
          // ignore storage access issues
        }

        if (usdInr <= 0) {
          const fxRes = await fetch('https://open.er-api.com/v6/latest/USD');
          if (fxRes.ok) {
            const fxJson = (await fxRes.json()) as { rates?: { INR?: number } };
            usdInr = Number(fxJson?.rates?.INR) || 0;
            if (usdInr > 0) {
              try {
                sessionStorage.setItem('rm_fx_usd_inr', JSON.stringify({ rate: usdInr, ts: Date.now() }));
              } catch {
                // ignore storage access issues
              }
            }
          }
        }
        if (usdInr > 0) {
          inrPerOz = xauUsd * usdInr;
        }
      }
    }
  } catch {
    // fallback below
  }

  if (inrPerOz <= 0) {
    try {
      const cdnRes = await fetch('https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/xau.json', { cache: 'no-store' });
      if (cdnRes.ok) {
        const cdnJson = (await cdnRes.json()) as { xau?: { inr?: number } };
        inrPerOz = Number(cdnJson?.xau?.inr) || 0;
      }
    } catch {
      // failed cleanly
    }
  }

  if (inrPerOz <= 0) {
    return null;
  }

  const r24 = Math.round(((inrPerOz / ozToGram) * mult) * 100) / 100;
  const nowLabel = new Date().toLocaleTimeString('en-IN', {
    day: '2-digit',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
  });

  return [
    { purity: '24K', ratePerGram: r24, effectiveAt: nowLabel },
    { purity: '22K', ratePerGram: Math.round(r24 * (22 / 24) * 100) / 100, effectiveAt: nowLabel },
    { purity: '20K', ratePerGram: Math.round(r24 * (20 / 24) * 100) / 100, effectiveAt: nowLabel },
    { purity: '18K', ratePerGram: Math.round(r24 * (18 / 24) * 100) / 100, effectiveAt: nowLabel },
  ];
}
