<?php
declare(strict_types=1);

// Fallback entry point when Apache mod_rewrite is unavailable at hosting root
header('Location: public_html/index.php', true, 302);
exit;
