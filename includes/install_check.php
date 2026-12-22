<?php
/**
 * Installation Check
 * 
 * Verifies if the Supabase data store is initialized.
 * Redirects to install.php when the core data set is missing.
 */

function isInstalled() {
    return SupabaseCsvStorage::isInstalled();
}

// Global Redirect Logic
$currentPage = basename($_SERVER['PHP_SELF']);
$inApiDir = (strpos($_SERVER['PHP_SELF'], '/api/') !== false);
$inPagesDir = (strpos($_SERVER['PHP_SELF'], '/pages/') !== false);

$prefix = ($inPagesDir || $inApiDir) ? '../' : '';

// Pages that are allowed even if not installed
$allowedPages = ['install.php', 'installer_actions.php', 'restore_data.php'];

if (!isInstalled()) {
    if (!in_array($currentPage, $allowedPages) && !$inApiDir) {
        header("Location: " . $prefix . "install.php");
        exit();
    }
} else {
    // If installed, prevent access to install.php
    if ($currentPage === 'install.php') {
        header("Location: " . $prefix . "index.php");
        exit();
    }
}

