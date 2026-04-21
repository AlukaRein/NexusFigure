<?php
// Temporary redirect shim: some places still link to /NexusFigure/product.php?id=...
// This file redirects to the canonical pages/product.php while preserving query string.

// Build target path
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$target = '/NexusFigure/pages/product.php';
if ($id > 0) {
    $target .= '?id=' . $id;
}

// Use 302 temporary redirect so it's easy to change later
header('Location: ' . $target, true, 302);
exit;
