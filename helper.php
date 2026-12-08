<?php

declare(strict_types=1);

// Single entry point. Load declarations only; initialization belongs to the application.
if (PHP_VERSION_ID < 80200) {
    throw new RuntimeException('PHP Helper requires PHP 8.2 or later.');
}

require_once __DIR__ . '/QueryHelper.php';
require_once __DIR__ . '/LogHelper/LogHelper.php';
require_once __DIR__ . '/Utilities/DateHelper.php';
require_once __DIR__ . '/Utilities/NumberHelper.php';
require_once __DIR__ . '/Utilities/StringHelper.php';
require_once __DIR__ . '/Utilities/ValidationHelper.php';
require_once __DIR__ . '/SessionHelper/SessionHelper.php';
require_once __DIR__ . '/EnvHelper/EnvHelper.php';
require_once __DIR__ . '/LicenseHelper/LicenseHelper.php';
require_once __DIR__ . '/ComponentHelper/ComponentHelper.php';
require_once __DIR__ . '/CsvHelper/CsvHelper.php';
require_once __DIR__ . '/PdfHelper/PdfHelper.php';
require_once __DIR__ . '/EncryptionHelper/EncryptionHelper.php';
