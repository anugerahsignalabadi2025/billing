<?php
# Fungsi bersama database dan admin, termasuk validasi serta penyimpanan KTP.
# membuka koneksi ke database
function billing_db_connect()
{
    mysqli_report(MYSQLI_REPORT_OFF);
    $connection = mysqli_connect('localhost', 'root', 'maruto33', 'billing_asa');
    if (!$connection) {
        http_response_code(500);
        die('Koneksi database gagal: ' . htmlspecialchars(mysqli_connect_error(), ENT_QUOTES, 'UTF-8'));
    }

    return $connection;
}

# memeriksa apakah tabel admin sudah tersedia
function billing_admin_table_exists($connection)
{
    $result = mysqli_query($connection, "SHOW TABLES LIKE 'app_admin_users'");
    if (!$result) {
        http_response_code(500);
        die('Gagal memeriksa tabel akun admin: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }

    $exists = mysqli_num_rows($result) > 0;
    mysqli_free_result($result);
    return $exists;
}

# melepas kunci yang dipakai saat migrasi data
function billing_release_data_ownership_lock($connection)
{
    $result = mysqli_query($connection, "SELECT RELEASE_LOCK('billing_data_ownership_v1') AS released");
    if (!$result) {
        http_response_code(500);
        die('Gagal melepaskan kunci migrasi isolasi data: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    $row = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    if ((int) ($row['released'] ?? 0) !== 1) {
        http_response_code(500);
        die('Kunci migrasi isolasi data tidak dapat dilepaskan.');
    }
}

# membuat dan memperbarui tabel admin serta log aktivitas
function billing_prepare_admin_tables($connection)
{
    $adminTableSql = "CREATE TABLE IF NOT EXISTS app_admin_users (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(64) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        can_create TINYINT(1) NOT NULL DEFAULT 0,
        can_delete TINYINT(1) NOT NULL DEFAULT 0,
        can_update TINYINT(1) NOT NULL DEFAULT 0,
        account_type VARCHAR(20) NOT NULL DEFAULT 'admin',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        last_seen_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!mysqli_query($connection, $adminTableSql)) {
        http_response_code(500);
        die('Gagal menyiapkan tabel akun admin: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }

    $accountTypeResult = mysqli_query($connection, "SHOW COLUMNS FROM app_admin_users LIKE 'account_type'");
    if (!$accountTypeResult) {
        http_response_code(500);
        die('Gagal memeriksa jenis akun admin: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    $hasAccountType = mysqli_num_rows($accountTypeResult) > 0;
    mysqli_free_result($accountTypeResult);
    if (!$hasAccountType && !mysqli_query($connection, "ALTER TABLE app_admin_users ADD COLUMN account_type VARCHAR(20) NOT NULL DEFAULT 'admin' AFTER can_update")) {
        http_response_code(500);
        die('Gagal menambahkan jenis akun admin: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }

    $columnResult = mysqli_query($connection, "SHOW COLUMNS FROM app_admin_users LIKE 'last_seen_at'");
    if (!$columnResult) {
        http_response_code(500);
        die('Gagal memeriksa kolom aktivitas admin: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    $hasLastSeen = mysqli_num_rows($columnResult) > 0;
    mysqli_free_result($columnResult);
    if (!$hasLastSeen && !mysqli_query($connection, 'ALTER TABLE app_admin_users ADD COLUMN last_seen_at DATETIME NULL AFTER is_active')) {
        http_response_code(500);
        die('Gagal menambahkan data last online: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }

    $activityTableSql = "CREATE TABLE IF NOT EXISTS app_admin_activity_log (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        admin_user_id INT UNSIGNED NULL,
        username VARCHAR(64) NOT NULL,
        activity VARCHAR(100) NOT NULL,
        page VARCHAR(100) NULL,
        target_id VARCHAR(100) NULL,
        ip_address VARCHAR(45) NULL,
        user_agent VARCHAR(255) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_activity_created_at (created_at),
        INDEX idx_activity_username (username)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!mysqli_query($connection, $activityTableSql)) {
        http_response_code(500);
        die('Gagal menyiapkan tabel log aktivitas: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
}

# menyiapkan tabel pelanggan rujukan sales
function billing_prepare_sales_referrals($connection)
{
    billing_prepare_admin_tables($connection);

    $tableSql = "CREATE TABLE IF NOT EXISTS sales_referrals (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        sales_admin_id INT UNSIGNED NOT NULL,
        created_by_admin_id INT UNSIGNED NULL,
        nama VARCHAR(150) NOT NULL,
        notlp VARCHAR(50) NULL,
        alamat TEXT NULL,
        paket VARCHAR(100) NULL,
        komisi DECIMAL(12,2) NULL DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_sales_referrals_agent (sales_admin_id),
        INDEX idx_sales_referrals_creator (created_by_admin_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!mysqli_query($connection, $tableSql)) {
        http_response_code(500);
        die('Gagal menyiapkan tabel pelanggan sales: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }

    $commissionColumnResult = mysqli_query($connection, "SHOW COLUMNS FROM sales_referrals LIKE 'komisi'");
    if (!$commissionColumnResult) {
        http_response_code(500);
        die('Gagal memeriksa kolom komisi sales: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    $hasCommission = mysqli_num_rows($commissionColumnResult) > 0;
    mysqli_free_result($commissionColumnResult);
    if (!$hasCommission) {
        if (!mysqli_query($connection, 'ALTER TABLE sales_referrals ADD COLUMN komisi DECIMAL(12,2) NULL DEFAULT NULL AFTER paket')) {
            http_response_code(500);
            die('Gagal menambahkan kolom komisi sales: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
        }
        if (!mysqli_query($connection, 'UPDATE sales_referrals SET komisi = 20000 WHERE komisi IS NULL')) {
            http_response_code(500);
            die('Gagal mengisi komisi awal pelanggan sales: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
        }
    }
}

# menambahkan kolom dan aturan pemisahan data tiap admin
function billing_prepare_data_ownership($connection)
{
    $migrationTableSql = "CREATE TABLE IF NOT EXISTS app_schema_migrations (
        migration_key VARCHAR(100) NOT NULL PRIMARY KEY,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!mysqli_query($connection, $migrationTableSql)) {
        http_response_code(500);
        die('Gagal menyiapkan pencatatan migrasi database: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }

    $migrationKey = 'data_owner_admin_id_v1';
    $constraintsMigrationKey = 'owner_scoped_unique_keys_v1';
    $completionStmt = mysqli_prepare($connection, 'SELECT COUNT(DISTINCT migration_key) AS completed FROM app_schema_migrations WHERE migration_key IN (?, ?)');
    if (!$completionStmt) {
        http_response_code(500);
        die('Gagal memeriksa status migrasi isolasi data: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    mysqli_stmt_bind_param($completionStmt, 'ss', $migrationKey, $constraintsMigrationKey);
    if (!mysqli_stmt_execute($completionStmt)) {
        $error = mysqli_stmt_error($completionStmt);
        mysqli_stmt_close($completionStmt);
        http_response_code(500);
        die('Gagal memeriksa status migrasi isolasi data: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
    }
    $completionResult = mysqli_stmt_get_result($completionStmt);
    $migrationsComplete = (int) mysqli_fetch_assoc($completionResult)['completed'] === 2;
    mysqli_stmt_close($completionStmt);
    if ($migrationsComplete) {
        return;
    }

    $lockResult = mysqli_query($connection, "SELECT GET_LOCK('billing_data_ownership_v1', 15) AS lock_acquired");
    if (!$lockResult) {
        http_response_code(500);
        die('Gagal mengunci migrasi isolasi data: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    $lockRow = mysqli_fetch_assoc($lockResult);
    mysqli_free_result($lockResult);
    if ((int) ($lockRow['lock_acquired'] ?? 0) !== 1) {
        http_response_code(503);
        die('Migrasi isolasi data sedang berjalan. Silakan muat ulang halaman.');
    }

    $completionStmt = mysqli_prepare($connection, 'SELECT COUNT(DISTINCT migration_key) AS completed FROM app_schema_migrations WHERE migration_key IN (?, ?)');
    if (!$completionStmt) {
        http_response_code(500);
        die('Gagal memeriksa status migrasi isolasi data: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    mysqli_stmt_bind_param($completionStmt, 'ss', $migrationKey, $constraintsMigrationKey);
    if (!mysqli_stmt_execute($completionStmt)) {
        $error = mysqli_stmt_error($completionStmt);
        mysqli_stmt_close($completionStmt);
        http_response_code(500);
        die('Gagal memeriksa status migrasi isolasi data: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
    }
    $completionResult = mysqli_stmt_get_result($completionStmt);
    $migrationsComplete = (int) mysqli_fetch_assoc($completionResult)['completed'] === 2;
    mysqli_stmt_close($completionStmt);
    if ($migrationsComplete) {
        billing_release_data_ownership_lock($connection);
        return;
    }

    $migrationStmt = mysqli_prepare($connection, 'SELECT 1 FROM app_schema_migrations WHERE migration_key = ?');
    if (!$migrationStmt) {
        http_response_code(500);
        die('Gagal memeriksa migrasi isolasi data: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    mysqli_stmt_bind_param($migrationStmt, 's', $migrationKey);
    if (!mysqli_stmt_execute($migrationStmt)) {
        $error = mysqli_stmt_error($migrationStmt);
        mysqli_stmt_close($migrationStmt);
        http_response_code(500);
        die('Gagal memeriksa migrasi isolasi data: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
    }
    $migrationResult = mysqli_stmt_get_result($migrationStmt);
    $migrationApplied = mysqli_fetch_assoc($migrationResult) !== null;
    mysqli_stmt_close($migrationStmt);
    if (!$migrationApplied) {
        foreach (['datapelangganasa', 'omset', 'pengeluaran_tetap', 'pengeluaran_takterduga', 'arsip_bulanan'] as $table) {
            $columnResult = mysqli_query($connection, "SHOW COLUMNS FROM `$table` LIKE 'owner_admin_id'");
            if (!$columnResult) {
                http_response_code(500);
                die('Gagal memeriksa struktur tabel ' . htmlspecialchars($table, ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
            }
            $hasOwnerColumn = mysqli_num_rows($columnResult) > 0;
            mysqli_free_result($columnResult);
            if (!$hasOwnerColumn && !mysqli_query($connection, "ALTER TABLE `$table` ADD COLUMN owner_admin_id INT UNSIGNED NULL, ADD INDEX idx_owner_admin_id (owner_admin_id)")) {
                http_response_code(500);
                die('Gagal menambahkan pemilik data ke tabel ' . htmlspecialchars($table, ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
            }
        }

        $markStmt = mysqli_prepare($connection, 'INSERT INTO app_schema_migrations (migration_key) VALUES (?)');
        if (!$markStmt) {
            http_response_code(500);
            die('Gagal menyiapkan pencatatan migrasi isolasi data: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
        }
        mysqli_stmt_bind_param($markStmt, 's', $migrationKey);
        if (!mysqli_stmt_execute($markStmt)) {
            $error = mysqli_stmt_error($markStmt);
            mysqli_stmt_close($markStmt);
            http_response_code(500);
            die('Gagal menyimpan status migrasi isolasi data: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
        }
        mysqli_stmt_close($markStmt);
    }

    $checkConstraintsStmt = mysqli_prepare($connection, 'SELECT 1 FROM app_schema_migrations WHERE migration_key = ?');
    if (!$checkConstraintsStmt) {
        http_response_code(500);
        die('Gagal memeriksa batas data akun: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    mysqli_stmt_bind_param($checkConstraintsStmt, 's', $constraintsMigrationKey);
    if (!mysqli_stmt_execute($checkConstraintsStmt)) {
        $error = mysqli_stmt_error($checkConstraintsStmt);
        mysqli_stmt_close($checkConstraintsStmt);
        http_response_code(500);
        die('Gagal memeriksa batas data akun: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
    }
    $constraintsResult = mysqli_stmt_get_result($checkConstraintsStmt);
    $constraintsApplied = mysqli_fetch_assoc($constraintsResult) !== null;
    mysqli_stmt_close($checkConstraintsStmt);
    if ($constraintsApplied) {
        billing_release_data_ownership_lock($connection);
        return;
    }

    $indexes = [
        'datapelangganasa' => 'uq_owner_address',
        'omset' => 'uq_owner_customer_period',
    ];
    foreach ($indexes as $table => $newIndex) {
        $indexResult = mysqli_query($connection, "SHOW INDEX FROM `$table`");
        if (!$indexResult) {
            http_response_code(500);
            die('Gagal memeriksa index tabel ' . htmlspecialchars($table, ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
        }
        $uniqueGroups = [];
        while ($index = mysqli_fetch_assoc($indexResult)) {
            if ((int) $index['Non_unique'] === 0) {
                $uniqueGroups[$index['Key_name']][(int) $index['Seq_in_index']] = $index['Column_name'];
            }
        }
        mysqli_free_result($indexResult);

        $oldGroups = $table === 'datapelangganasa'
            ? [['alamat']]
            : [['customer_id', 'periode']];
        foreach ($uniqueGroups as $keyName => $columns) {
            ksort($columns);
            if (in_array(array_values($columns), $oldGroups, true)) {
                $quotedKey = str_replace('`', '``', $keyName);
                if (!mysqli_query($connection, "ALTER TABLE `$table` DROP INDEX `$quotedKey`")) {
                    http_response_code(500);
                    die('Gagal memperbarui index tabel ' . htmlspecialchars($table, ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
                }
            }
        }

        $targetColumns = $table === 'datapelangganasa'
            ? ['owner_admin_id', 'alamat']
            : ['owner_admin_id', 'customer_id', 'periode'];
        if (!in_array($targetColumns, array_map('array_values', $uniqueGroups), true) &&
            !mysqli_query($connection, "ALTER TABLE `$table` ADD UNIQUE KEY `$newIndex` (" . implode(', ', $targetColumns) . ')')) {
            http_response_code(500);
            die('Gagal membuat index data per akun di tabel ' . htmlspecialchars($table, ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
        }
    }

    $markConstraintsStmt = mysqli_prepare($connection, 'INSERT INTO app_schema_migrations (migration_key) VALUES (?)');
    if (!$markConstraintsStmt) {
        http_response_code(500);
        die('Gagal menyiapkan status migrasi index akun: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    mysqli_stmt_bind_param($markConstraintsStmt, 's', $constraintsMigrationKey);
    if (!mysqli_stmt_execute($markConstraintsStmt)) {
        $error = mysqli_stmt_error($markConstraintsStmt);
        mysqli_stmt_close($markConstraintsStmt);
        http_response_code(500);
        die('Gagal menyimpan status migrasi index akun: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
    }
    mysqli_stmt_close($markConstraintsStmt);
    billing_release_data_ownership_lock($connection);
}

# mengambil ID admin yang sedang mengelola data
function billing_data_owner_id()
{
    if (!empty($_SESSION['is_superadmin'])) {
        return isset($_SESSION['acting_as_admin_id']) ? (int) $_SESSION['acting_as_admin_id'] : null;
    }

    return isset($_SESSION['admin_user_id']) ? (int) $_SESSION['admin_user_id'] : null;
}

# mengubah ID pemilik data menjadi nilai untuk query SQL
function billing_data_owner_sql_value()
{
    $ownerId = billing_data_owner_id();
    return $ownerId === null ? 'NULL' : (string) (int) $ownerId;
}

# membuat filter SQL agar admin hanya melihat datanya sendiri
function billing_data_scope_sql($alias = '', $column = 'owner_admin_id')
{
    if (!empty($_SESSION['is_superadmin']) && !isset($_SESSION['acting_as_admin_id'])) {
        return '';
    }

    $ownerId = billing_data_owner_id();
    $qualifiedColumn = $alias === '' ? $column : $alias . '.' . $column;
    if ($ownerId === null) {
        return ' AND 1=0';
    }

    return ' AND ' . $qualifiedColumn . ' = ' . (int) $ownerId;
}

# membatasi ODP yang dapat dipakai bersama atau milik admin aktif
function billing_odp_scope_sql($alias = '')
{
    if (!empty($_SESSION['is_superadmin']) && !isset($_SESSION['acting_as_admin_id'])) {
        return '';
    }

    $ownerId = billing_data_owner_id();
    if ($ownerId === null) {
        return ' AND 1=0';
    }

    $qualifiedColumn = $alias === '' ? 'owner_admin_id' : $alias . '.owner_admin_id';
    return ' AND (' . $qualifiedColumn . ' IS NULL OR ' . $qualifiedColumn . ' = ' . (int) $ownerId . ')';
}

# menyimpan KTP di luar direktori publik dan hanya menyimpan nama file aman
function billing_save_ktp_upload($upload)
{
    $emptyUpload = ['storage_key' => null, 'original_name' => null, 'error' => null];
    if (!is_array($upload) || !isset($upload['error'])) {
        return $emptyUpload;
    }

    if ((int) $upload['error'] === UPLOAD_ERR_NO_FILE) {
        return $emptyUpload;
    }
    if ((int) $upload['error'] !== UPLOAD_ERR_OK) {
        return ['storage_key' => null, 'original_name' => null, 'error' => 'Unggah KTP gagal. Coba pilih file kembali.'];
    }
    if (!isset($upload['size'], $upload['tmp_name'], $upload['name']) || !is_string($upload['tmp_name']) ||
        !is_numeric($upload['size']) || (int) $upload['size'] < 1 || (int) $upload['size'] > 5 * 1024 * 1024) {
        return ['storage_key' => null, 'original_name' => null, 'error' => 'Ukuran file KTP harus lebih dari 0 dan maksimal 5 MB.'];
    }
    if (!is_uploaded_file($upload['tmp_name'])) {
        return ['storage_key' => null, 'original_name' => null, 'error' => 'File KTP tidak valid. Silakan unggah ulang.'];
    }

    $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($fileInfo === false) {
        return ['storage_key' => null, 'original_name' => null, 'error' => 'Pemeriksaan jenis file KTP tidak tersedia di server.'];
    }
    $mimeType = finfo_file($fileInfo, $upload['tmp_name']);
    finfo_close($fileInfo);
    $extensionByMime = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];
    if (!is_string($mimeType) || !isset($extensionByMime[$mimeType])) {
        return ['storage_key' => null, 'original_name' => null, 'error' => 'Format KTP harus JPG, PNG, WEBP, atau PDF.'];
    }

    $originalName = basename(str_replace('\\', '/', (string) $upload['name']));
    $originalName = preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName);
    $originalName = trim((string) $originalName);
    if ($originalName === '') {
        $originalName = 'KTP.' . $extensionByMime[$mimeType];
    }
    $originalName = mb_substr($originalName, 0, 255, 'UTF-8');

    $directory = dirname(__DIR__) . '/billing-private/ktp';
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        return ['storage_key' => null, 'original_name' => null, 'error' => 'Folder penyimpanan KTP tidak dapat dibuat.'];
    }
    if (!is_writable($directory)) {
        return ['storage_key' => null, 'original_name' => null, 'error' => 'Folder penyimpanan KTP tidak dapat ditulis oleh server.'];
    }

    $storageKey = bin2hex(random_bytes(16)) . '.' . $extensionByMime[$mimeType];
    if (!move_uploaded_file($upload['tmp_name'], $directory . '/' . $storageKey)) {
        return ['storage_key' => null, 'original_name' => null, 'error' => 'File KTP gagal disimpan. Periksa izin folder penyimpanan.'];
    }

    return ['storage_key' => $storageKey, 'original_name' => $originalName, 'error' => null];
}

# menghapus file KTP berdasarkan kunci acak buatan server
function billing_delete_ktp_upload($storageKey)
{
    if (!is_string($storageKey) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $storageKey)) {
        return false;
    }

    $path = dirname(__DIR__) . '/billing-private/ktp/' . $storageKey;
    return !is_file($path) || unlink($path);
}

# menghapus unggahan KTP lama hanya jika tidak dipakai pelanggan lain
function billing_delete_unused_ktp_upload($connection, $storageKey)
{
    if (!is_string($storageKey) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $storageKey)) {
        return false;
    }

    $stmt = mysqli_prepare($connection, 'SELECT COUNT(*) AS references_count FROM datapelangganasa WHERE ktp_storage_key = ?');
    if (!$stmt) {
        error_log('Unable to check KTP upload references: ' . mysqli_error($connection));
        return false;
    }
    mysqli_stmt_bind_param($stmt, 's', $storageKey);
    if (!mysqli_stmt_execute($stmt)) {
        error_log('Unable to check KTP upload references: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return false;
    }
    $result = mysqli_stmt_get_result($stmt);
    if (!$result) {
        error_log('Unable to read KTP upload references: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return false;
    }
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    return (int) ($row['references_count'] ?? 0) > 0 || billing_delete_ktp_upload($storageKey);
}

# menyiapkan tabel pembayaran dan memindahkan data pembayaran lama
function billing_prepare_payment_records($connection)
{
    $tableSql = "CREATE TABLE IF NOT EXISTS omset_pembayaran (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        omset_id BIGINT UNSIGNED NOT NULL,
        nominal DECIMAL(15,2) NOT NULL,
        metode_pembayaran VARCHAR(100) NULL,
        tanggal DATE NOT NULL,
        legacy_import TINYINT(1) NULL DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_omset_pembayaran_legacy (omset_id, legacy_import),
        INDEX idx_omset_pembayaran_tanggal (tanggal),
        INDEX idx_omset_pembayaran_omset (omset_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if (!mysqli_query($connection, $tableSql)) {
        http_response_code(500);
        die('Gagal menyiapkan tabel pembayaran: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }

    $migrationKey = 'omset_payment_records_v1';
    $migrationStmt = mysqli_prepare($connection, 'SELECT 1 FROM app_schema_migrations WHERE migration_key = ?');
    if (!$migrationStmt) {
        http_response_code(500);
        die('Gagal memeriksa migrasi pembayaran: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    mysqli_stmt_bind_param($migrationStmt, 's', $migrationKey);
    if (!mysqli_stmt_execute($migrationStmt)) {
        $error = mysqli_stmt_error($migrationStmt);
        mysqli_stmt_close($migrationStmt);
        http_response_code(500);
        die('Gagal memeriksa migrasi pembayaran: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
    }
    $migrationResult = mysqli_stmt_get_result($migrationStmt);
    $migrationApplied = mysqli_fetch_assoc($migrationResult) !== null;
    mysqli_stmt_close($migrationStmt);
    if ($migrationApplied) {
        return;
    }

    $lockResult = mysqli_query($connection, "SELECT GET_LOCK('billing_omset_payment_records_v1', 15) AS lock_acquired");
    if (!$lockResult) {
        http_response_code(500);
        die('Gagal mengunci migrasi pembayaran: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    $lockRow = mysqli_fetch_assoc($lockResult);
    mysqli_free_result($lockResult);
    if ((int) ($lockRow['lock_acquired'] ?? 0) !== 1) {
        http_response_code(503);
        die('Migrasi pembayaran sedang berjalan. Silakan muat ulang halaman.');
    }

    $migrationStmt = mysqli_prepare($connection, 'SELECT 1 FROM app_schema_migrations WHERE migration_key = ?');
    if (!$migrationStmt) {
        http_response_code(500);
        die('Gagal memeriksa migrasi pembayaran: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    mysqli_stmt_bind_param($migrationStmt, 's', $migrationKey);
    if (!mysqli_stmt_execute($migrationStmt)) {
        $error = mysqli_stmt_error($migrationStmt);
        mysqli_stmt_close($migrationStmt);
        http_response_code(500);
        die('Gagal memeriksa migrasi pembayaran: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
    }
    $migrationResult = mysqli_stmt_get_result($migrationStmt);
    $migrationApplied = mysqli_fetch_assoc($migrationResult) !== null;
    mysqli_stmt_close($migrationStmt);

    if (!$migrationApplied) {
        $importSql = "INSERT INTO omset_pembayaran (omset_id, nominal, metode_pembayaran, tanggal, legacy_import)
            SELECT o.id, o.dibayar, NULLIF(TRIM(o.metode_pembayaran), ''), COALESCE(o.tanggal, CURRENT_DATE()), 1
            FROM omset o
            WHERE o.dibayar > 0";
        if (!mysqli_query($connection, $importSql)) {
            $error = mysqli_error($connection);
            mysqli_query($connection, "SELECT RELEASE_LOCK('billing_omset_payment_records_v1')");
            http_response_code(500);
            die('Gagal mengimpor pembayaran lama: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
        }

        $markStmt = mysqli_prepare($connection, 'INSERT INTO app_schema_migrations (migration_key) VALUES (?)');
        if (!$markStmt) {
            $error = mysqli_error($connection);
            mysqli_query($connection, "SELECT RELEASE_LOCK('billing_omset_payment_records_v1')");
            http_response_code(500);
            die('Gagal menyiapkan status migrasi pembayaran: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
        }
        mysqli_stmt_bind_param($markStmt, 's', $migrationKey);
        if (!mysqli_stmt_execute($markStmt)) {
            $error = mysqli_stmt_error($markStmt);
            mysqli_stmt_close($markStmt);
            mysqli_query($connection, "SELECT RELEASE_LOCK('billing_omset_payment_records_v1')");
            http_response_code(500);
            die('Gagal menyimpan status migrasi pembayaran: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
        }
        mysqli_stmt_close($markStmt);
    }

    $releaseResult = mysqli_query($connection, "SELECT RELEASE_LOCK('billing_omset_payment_records_v1') AS released");
    if (!$releaseResult) {
        http_response_code(500);
        die('Gagal melepaskan kunci migrasi pembayaran: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    $releaseRow = mysqli_fetch_assoc($releaseResult);
    mysqli_free_result($releaseResult);
    if ((int) ($releaseRow['released'] ?? 0) !== 1) {
        http_response_code(500);
        die('Kunci migrasi pembayaran tidak dapat dilepaskan.');
    }
}

# menyimpan aktivitas admin ke log
function billing_log_activity($username, $activity, $page = null, $targetId = null, $adminUserId = null)
{
    $connection = billing_db_connect();
    billing_prepare_admin_tables($connection);
    $username = substr((string) $username, 0, 64);
    $activity = substr((string) $activity, 0, 100);
    $page = $page === null ? null : substr((string) $page, 0, 100);
    $targetId = $targetId === null ? null : substr((string) $targetId, 0, 100);
    $ipAddress = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
    $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
    $stmt = mysqli_prepare($connection, 'INSERT INTO app_admin_activity_log (admin_user_id, username, activity, page, target_id, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?)');
    if (!$stmt) {
        $error = mysqli_error($connection);
        mysqli_close($connection);
        http_response_code(500);
        die('Gagal menyiapkan pencatatan aktivitas: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
    }
    mysqli_stmt_bind_param($stmt, 'issssss', $adminUserId, $username, $activity, $page, $targetId, $ipAddress, $userAgent);
    if (!mysqli_stmt_execute($stmt)) {
        $error = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        mysqli_close($connection);
        http_response_code(500);
        die('Gagal menyimpan log aktivitas: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
    }
    mysqli_stmt_close($stmt);
    mysqli_close($connection);
}

# menghentikan proses jika admin tidak punya izin
function billing_require_permission($permission)
{
    if (!billing_can($permission)) {
        http_response_code(403);
        die('Anda tidak memiliki izin untuk melakukan aksi ini.');
    }
}

# memeriksa izin yang dimiliki admin
function billing_can($permission)
{
    return !empty($_SESSION['is_superadmin']) || !empty($_SESSION['permissions'][$permission]);
}
