<?php
/**
 * Site root. Apache needs an index.php at the document root: with Options -Indexes (.htaccess) the
 * bare domain would otherwise 403. It requires (not redirects to) the Residents Portal home page, so
 * the public front page stays at the root address.
 */

require __DIR__ . '/modules/resident/index.php';
