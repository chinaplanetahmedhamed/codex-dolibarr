<?php
// CLI/loopback fixture only: the router already supplied synthetic Dolibarr globals.
if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) exit;
return 1;
