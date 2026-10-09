<?php
/**
 * A redirect kept for old links, the chatbot's "track my request" reply and the controller's
 * redirects: My Requests is a section of index.php, and My Documents is the ?tab=documents tab.
 */

require_once __DIR__ . '/../../../includes/init.php';

header('Location: ' . BASE_URL . '/modules/resident/document-request/index.php?tab=documents');
exit;
