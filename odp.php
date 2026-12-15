<?php
# Halaman peta ODP: melihat titik KML, memilih koordinat, dan menambah ODP.
require_once __DIR__ . '/auth.php';

$connection = billing_db_connect();
$odpMarkerColors = [
    '#e74a3b' => 'Merah',
    '#f39c12' => 'Oranye',
    '#f1c40f' => 'Kuning',
    '#2ecc71' => 'Hijau',
    '#16a085' => 'Toska',
    '#3498db' => 'Biru',
    '#8e44ad' => 'Ungu',
];
$defaultOdpMarkerColor = '#e74a3b';
$message = '';
$messageType = 'success';
if (($_GET['updated_splitter'] ?? '') === '1') {
    $message = 'Splitter ODP berhasil diperbarui.';
}
if (($_GET['updated_color'] ?? '') === '1') {
    $message = 'Warna penanda ODP berhasil diperbarui.';
}
if (($_GET['created'] ?? '') === '1') {
    $message = 'ODP berhasil ditambahkan.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_odp_splitter') {
    billing_require_permission('update');
    $postedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    $odpId = filter_var($_POST['odp_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $postedRatio = trim((string) ($_POST['splitter_ratio'] ?? ''));
    $ratio = null;
    if ($postedRatio !== '') {
        $validatedRatio = filter_var($postedRatio, FILTER_VALIDATE_INT);
        if ($validatedRatio === false || !in_array($validatedRatio, [2, 4, 8, 16, 32, 64], true)) {
            $message = 'Pilih rasio splitter PLC yang tersedia.';
            $messageType = 'danger';
        } else {
            $ratio = $validatedRatio;
        }
    }

    if (!hash_equals($_SESSION['csrf_token'] ?? '', $postedToken)) {
        $message = 'Permintaan tidak valid. Muat ulang halaman dan coba lagi.';
        $messageType = 'danger';
    } elseif (!$odpId) {
        $message = 'ODP yang dipilih tidak valid.';
        $messageType = 'danger';
    } elseif ($message === '') {
        $updateSplitter = mysqli_prepare(
            $connection,
            'UPDATE odp SET splitter_ratio = ? WHERE id = ?' . billing_odp_scope_sql()
        );
        if (!$updateSplitter) {
            http_response_code(500);
            die('Gagal menyiapkan perubahan splitter ODP: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
        }
        mysqli_stmt_bind_param($updateSplitter, 'ii', $ratio, $odpId);
        if (!mysqli_stmt_execute($updateSplitter)) {
            $error = mysqli_stmt_error($updateSplitter);
            mysqli_stmt_close($updateSplitter);
            http_response_code(500);
            die('Gagal menyimpan splitter ODP: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
        }
        mysqli_stmt_close($updateSplitter);
        header('Location: odp.php?updated_splitter=1');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_odp_color') {
    billing_require_permission('update');
    $postedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    $odpId = filter_var($_POST['odp_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $markerColor = is_string($_POST['marker_color'] ?? null) ? trim($_POST['marker_color']) : '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $postedToken)) {
        $message = 'Permintaan tidak valid. Muat ulang halaman dan coba lagi.';
        $messageType = 'danger';
    } elseif (!$odpId || !array_key_exists($markerColor, $odpMarkerColors)) {
        $message = 'Pilih warna penanda ODP yang tersedia.';
        $messageType = 'danger';
    } else {
        $updateColor = mysqli_prepare(
            $connection,
            'UPDATE odp SET marker_color = ? WHERE id = ?' . billing_odp_scope_sql()
        );
        if (!$updateColor) {
            http_response_code(500);
            die('Gagal menyiapkan perubahan warna ODP: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
        }
        mysqli_stmt_bind_param($updateColor, 'si', $markerColor, $odpId);
        if (!mysqli_stmt_execute($updateColor)) {
            $error = mysqli_stmt_error($updateColor);
            mysqli_stmt_close($updateColor);
            http_response_code(500);
            die('Gagal menyimpan warna ODP: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
        }
        mysqli_stmt_close($updateColor);
        header('Location: odp.php?updated_color=1');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_odp') {
    billing_require_permission('create');
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        $message = 'Permintaan tidak valid. Muat ulang halaman dan coba lagi.';
        $messageType = 'danger';
    } else {
        $name = trim($_POST['nama'] ?? '');
        $latitude = filter_var($_POST['latitude'] ?? '', FILTER_VALIDATE_FLOAT);
        $longitude = filter_var($_POST['longitude'] ?? '', FILTER_VALIDATE_FLOAT);
        $postedMarkerColor = is_string($_POST['marker_color'] ?? null) ? trim($_POST['marker_color']) : '';
        $markerColor = $odpMarkerColors[$postedMarkerColor] ?? null;
        $postedRatio = trim((string) ($_POST['splitter_ratio'] ?? ''));
        $ratio = null;
        if ($postedRatio !== '') {
            $validatedRatio = filter_var($postedRatio, FILTER_VALIDATE_INT);
            if ($validatedRatio === false || !in_array($validatedRatio, [2, 4, 8, 16, 32, 64], true)) {
                $message = 'Pilih rasio splitter PLC yang tersedia.';
                $messageType = 'danger';
            } else {
                $ratio = $validatedRatio;
            }
        }

        if (preg_match('/^.{1,150}$/us', $name) !== 1 || $latitude === false || $longitude === false ||
            $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            $message = 'Nama dan koordinat ODP wajib diisi dengan nilai yang valid.';
            $messageType = 'danger';
        } elseif ($markerColor === null) {
            $message = 'Pilih warna penanda ODP yang tersedia.';
            $messageType = 'danger';
        } elseif ($message === '') {
            $insert = mysqli_prepare(
                $connection,
                'INSERT INTO odp (nama, latitude, longitude, splitter_ratio, marker_color, owner_admin_id) VALUES (?, ?, ?, ?, ?, ' . billing_data_owner_sql_value() . ')'
            );
            if (!$insert) {
                http_response_code(500);
                die('Gagal menyiapkan penyimpanan ODP: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
            }
            mysqli_stmt_bind_param($insert, 'sddis', $name, $latitude, $longitude, $ratio, $postedMarkerColor);
            if (!mysqli_stmt_execute($insert)) {
                $error = mysqli_stmt_error($insert);
                mysqli_stmt_close($insert);
                http_response_code(500);
                die('Gagal menyimpan ODP: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
            }
            mysqli_stmt_close($insert);
            header('Location: odp.php?created=1');
            exit;
        }
    }
}

$odpQuery = 'SELECT id, nama, latitude, longitude, splitter_ratio, marker_color FROM odp WHERE 1=1' . billing_odp_scope_sql() . ' ORDER BY nama';
$odpResult = mysqli_query($connection, $odpQuery);
if (!$odpResult) {
    http_response_code(500);
    die('Gagal mengambil data ODP. Pastikan menjalankan odp_schema.sql, odp_optical_schema.sql, dan odp_marker_color_schema.sql di phpMyAdmin. ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
}
$odps = [];
while ($row = mysqli_fetch_assoc($odpResult)) {
    $odps[] = [
        'id' => (int) $row['id'],
        'nama' => $row['nama'],
        'latitude' => (float) $row['latitude'],
        'longitude' => (float) $row['longitude'],
        'splitter_ratio' => $row['splitter_ratio'] === null ? null : (int) $row['splitter_ratio'],
        'marker_color' => array_key_exists($row['marker_color'], $odpMarkerColors) ? $row['marker_color'] : $defaultOdpMarkerColor,
    ];
}
if (($_GET['export'] ?? '') === 'kml') {
    $escapeXml = static function ($value) {
        return htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    };
    header('Content-Type: application/vnd.google-earth.kml+xml; charset=UTF-8');
    header('Content-Disposition: attachment; filename="odp_asa_' . date('Ymd') . '.kml"');
    header('Cache-Control: no-store, private');
    echo '<?xml version="1.0" encoding="UTF-8"?>';
    echo '<kml xmlns="http://www.opengis.net/kml/2.2"><Document><name>ODP ASA</name><open>1</open>';
    foreach ($odps as $odp) {
        $latitude = number_format($odp['latitude'], 7, '.', '');
        $longitude = number_format($odp['longitude'], 7, '.', '');
        $description = 'Koordinat: ' . $latitude . ', ' . $longitude;
        if ($odp['splitter_ratio'] !== null) {
            $description .= ' | Splitter: 1:' . $odp['splitter_ratio'];
        }
        $rgb = ltrim($odp['marker_color'], '#');
        $kmlColor = 'ff' . substr($rgb, 4, 2) . substr($rgb, 2, 2) . substr($rgb, 0, 2);
        echo '<Placemark><name>' . $escapeXml($odp['nama']) . '</name>';
        echo '<description>' . $escapeXml($description) . '</description>';
        echo '<Style><IconStyle><color>' . $kmlColor . '</color></IconStyle></Style>';
        echo '<ExtendedData><Data name="odp_id"><value>' . $odp['id'] . '</value></Data>';
        if ($odp['splitter_ratio'] !== null) {
            echo '<Data name="splitter_ratio"><value>' . $odp['splitter_ratio'] . '</value></Data>';
        }
        echo '<Data name="marker_color"><value>' . $escapeXml($odp['marker_color']) . '</value></Data>';
        echo '</ExtendedData><Point><coordinates>' . $longitude . ',' . $latitude . ',0</coordinates></Point></Placemark>';
    }
    echo '</Document></kml>';
    exit;
}
$splitterLossLabels = [2 => '3,7', 4 => '7,3', 8 => '10,5', 16 => '13,7', 32 => '17,1', 64 => '20,5'];
$odpJson = json_encode($odps, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
$focusOdpId = filter_var($_GET['odp_id'] ?? '', FILTER_VALIDATE_INT);
$focusOdpId = $focusOdpId === false ? 0 : (int) $focusOdpId;
$csrfToken = $_SESSION['csrf_token'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>ASA - ODP</title>
    <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">
    <link href="css/sb-admin-2.min.css" rel="stylesheet">
    <link href="css/responsive-admin.css" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <style>
        #map-preview { height: 320px; border-radius: .8rem; }
        #odp-map { height: min(62vh, 700px); min-height: 420px; border-radius: .8rem; overflow: hidden; }
        .map-preview-wrap { position: relative; }
        .map-preview-open { position: absolute; right: 16px; bottom: 16px; z-index: 500; border-radius: 999px; padding: .55rem 1rem; box-shadow: 0 .35rem 1rem rgba(0,0,0,.2); }
        .map-tool-panel { position: relative; z-index: 600; }
        .odp-map-card { border: 0; border-radius: 1rem; overflow: hidden; }
        .odp-map-card .card-header { background: linear-gradient(120deg, #112b46, #176b87); color: #fff; padding: 1rem 1.25rem; }
        .odp-map-card .card-header .text-primary { color: #fff !important; }
        .map-search-panel { border: 1px solid #e6edf4; border-radius: .9rem; background: #fff; box-shadow: 0 .4rem 1.2rem rgba(31,55,80,.06); }
        .map-preview-wrap { overflow: hidden; border-radius: .8rem; box-shadow: 0 .5rem 1.5rem rgba(20,40,60,.13); }
        .map-info-bar { display: flex; flex-wrap: wrap; gap: .6rem 1.4rem; align-items: center; padding: .7rem 1rem; color: #dce8f3; background: #102437; border-radius: .7rem; font-size: .82rem; }
        .map-info-bar strong { color: #fff; font-weight: 700; }
        .odp-label { background: rgba(15, 31, 47, .88); border: 1px solid rgba(255,255,255,.55); border-radius: .35rem; color: #fff; font-size: 12px; font-weight: 700; padding: 3px 7px; text-shadow: 0 1px 2px #111; box-shadow: 0 2px 6px rgba(0,0,0,.35); white-space: nowrap; }
        .odp-label.leaflet-tooltip-top:before { border-top-color: rgba(15, 31, 47, .88); }
        .odp-map-icon { border: 0; background: transparent; }
        .odp-map-marker { display: block; width: 32px; height: 38px; font-size: 32px; line-height: 38px; text-align: center; text-shadow: 0 2px 4px rgba(0,0,0,.55); }
        .odp-color-swatch { display: inline-block; width: 1rem; height: 1rem; margin-right: .35rem; border: 1px solid rgba(0,0,0,.18); border-radius: 50%; vertical-align: -2px; }
        #mapModal .modal-body { max-height: calc(100vh - 90px); overflow-x: hidden; overflow-y: auto; }
        #mapModal .modal-dialog { max-width: min(96vw, 1600px); }
        #mapModal .modal-content { border: 0; border-radius: 1rem; overflow: hidden; }
        #mapModal .modal-header { background: #102437; color: #fff; border: 0; gap: .6rem; }
        #mapModal .modal-header .close { color: #fff; text-shadow: none; opacity: .8; }
        .map-tools { display: flex; flex-wrap: wrap; gap: .45rem; align-items: center; }
        .map-workspace { display: grid; min-width: 0; grid-template-columns: minmax(0, 1fr); gap: .75rem; }
        .map-workspace.with-street-view { grid-template-columns: minmax(0, 1.25fr) minmax(320px, .75fr); }
        .street-view-panel { display: none; min-width: 0; min-height: 360px; flex-direction: column; border-radius: .8rem; overflow: hidden; background: #101820; color: #fff; }
        .street-view-panel.is-open { display: flex; }
        .street-view-heading { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .6rem .8rem; }
        #street-view-frame { display: block; flex: 1; width: 100%; min-width: 0; min-height: 360px; border: 0; background: #18232c; }
        .compass-controls { display: flex; align-items: center; gap: .35rem; }
        #street-view-compass { display: inline-block; font-size: 1.35rem; color: #5ec8ff; transition: transform .2s ease; }
        .measure-panel { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .65rem .8rem; margin-top: .75rem; border: 1px solid #dfe8ef; border-radius: .7rem; background: #f7fafc; }
        .measure-panel.active { border-color: #1cc88a; background: #edfff7; }
        @media (max-width: 767.98px) {
            #map-preview { height: 250px; }
            #odp-map { min-height: 45vh; height: 45vh; }
            .map-workspace.with-street-view { grid-template-columns: minmax(0, 1fr); }
            .street-view-panel { min-height: 320px; }
            #street-view-frame { min-height: 280px; }
        }
    </style>
</head>
<body id="page-top">
    <div id="wrapper">
        <ul class="navbar-nav bg-gradient-primary sidebar sidebar-dark accordion" id="accordionSidebar">
            <a class="sidebar-brand d-flex align-items-center justify-content-center" href="index.php"><div class="sidebar-brand-text mx-3">ASA</div></a>
            <hr class="sidebar-divider my-0">
            <li class="nav-item"><a class="nav-link" href="index.php"><i class="fas fa-fw fa-tachometer-alt"></i><span>Dashboard</span></a></li>
            <li class="nav-item"><a class="nav-link" href="tables.php"><i class="fas fa-fw fa-table"></i><span>Daftar Pelanggan</span></a></li>
            <hr class="sidebar-divider d-none d-md-block">
            <li class="nav-item">
                <a class="nav-link collapsed" href="#" data-toggle="collapse" data-target="#collapseKeuangan" aria-expanded="false" aria-controls="collapseKeuangan">
                    <i class="fas fa-fw fa-wallet"></i><span>Keuangan</span>
                </a>
                <div id="collapseKeuangan" class="collapse" data-parent="#accordionSidebar">
                    <div class="bg-white py-2 collapse-inner rounded">
                        <h6 class="collapse-header">Menu Keuangan:</h6>
                        <a class="collapse-item" href="omset.php">Omset</a>
                        <a class="collapse-item" href="pengeluaran_tetap.php">Pengeluaran Tetap</a>
                        <a class="collapse-item" href="pengeluaran_takterduga.php">Pengeluaran Takterduga</a>
                    </div>
                </div>
            </li>
            <li class="nav-item active"><a class="nav-link" href="odp.php"><i class="fas fa-fw fa-sitemap"></i><span>ODP</span></a></li>
            <li class="nav-item"><a class="nav-link" href="acs.php"><i class="fas fa-fw fa-server"></i><span>ACS</span></a></li>
            <li class="nav-item"><a class="nav-link" href="database.php"><i class="fas fa-fw fa-database"></i><span>Database</span></a></li>
            <?php include __DIR__ . '/admin_menu.php'; ?>
        </ul>
        <div id="content-wrapper" class="d-flex flex-column">
            <div id="content">
                <nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 static-top shadow">
                    <button id="sidebarToggleTop" class="btn btn-link d-lg-none rounded-circle mr-3" aria-label="Buka atau tutup menu"><i class="fa fa-bars"></i></button>
                    <ul class="navbar-nav ml-auto"><li class="nav-item"><span class="nav-link"><?= htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); ?></span></li></ul>
                </nav>
                <div class="container-fluid">
                    <h1 class="h3 mb-4 text-gray-800">Peta Sebaran ODP</h1>
                    <?php if ($message !== ''): ?>
                        <div class="alert alert-<?= htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8'); ?>" role="alert"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <div class="card shadow mb-4 odp-map-card">
                        <div class="card-header py-3 d-flex justify-content-between align-items-center flex-wrap">
                            <h6 class="m-0 font-weight-bold text-primary">Peta jaringan</h6>
                            <div>
                                <a class="btn btn-outline-primary btn-sm mr-2" href="optic_calculation.php"><i class="fas fa-calculator"></i> Optic Calculation</a>
                                <a class="btn btn-outline-primary btn-sm mr-2" href="odp.php?export=kml" title="Unduh titik ODP sebagai KML untuk Google Earth"><i class="fas fa-download"></i> Export KML</a>
                                <span id="map-status" class="badge badge-info">Klik peta untuk memilih koordinat</span>
                            </div>
                        </div>
                        <div class="card-body">
                            <p class="text-muted">Daftar ODP di bawah berisi titik ODP yang dapat dihubungkan ke pelanggan. Peta juga memuat lokasi lain dan jalur dari file KML; lokasi lain tersebut bukan pilihan ODP pelanggan. Tekan tombol untuk membuka peta lebih besar.</p>
                            <div id="kml-summary" class="small text-muted mb-2">Memuat titik dan jalur dari file KML...</div>
                            <div class="map-preview-wrap mb-4">
                                <div id="map-preview" aria-label="Pratinjau peta ODP"></div>
                                <button type="button" class="btn btn-primary btn-sm map-preview-open" data-toggle="modal" data-target="#mapModal">
                                    <i class="fas fa-expand"></i> Buka peta
                                </button>
                            </div>

                            <?php if (billing_can('create')): ?>
                                <form method="post" class="border rounded p-3 mb-4">
                                    <h6 class="font-weight-bold text-gray-800">Tambah ODP</h6>
                                    <input type="hidden" name="action" value="create_odp">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                    <div class="form-row align-items-end">
                                        <div class="form-group col-md-2">
                                            <label for="odp-name">Nama ODP</label>
                                            <input id="odp-name" class="form-control" type="text" name="nama" maxlength="150" required>
                                        </div>
                                        <div class="form-group col-md-2">
                                            <label for="odp-latitude">Latitude</label>
                                            <input id="odp-latitude" class="form-control" type="number" name="latitude" step="any" min="-90" max="90" required>
                                        </div>
                                        <div class="form-group col-md-2">
                                            <label for="odp-longitude">Longitude</label>
                                            <input id="odp-longitude" class="form-control" type="number" name="longitude" step="any" min="-180" max="180" required>
                                        </div>
                                        <div class="form-group col-md-2">
                                            <label for="odp-splitter">Splitter PLC</label>
                                            <select id="odp-splitter" class="form-control" name="splitter_ratio">
                                                <option value="">Belum diatur</option>
                                                <option value="2">1:2 (~3,7 dB)</option>
                                                <option value="4">1:4 (~7,3 dB)</option>
                                                <option value="8">1:8 (~10,5 dB)</option>
                                                <option value="16">1:16 (~13,7 dB)</option>
                                                <option value="32">1:32 (~17,1 dB)</option>
                                                <option value="64">1:64 (~20,5 dB)</option>
                                            </select>
                                        </div>
                                        <div class="form-group col-md-2">
                                            <label for="odp-marker-color">Warna penanda <span id="odp-marker-color-preview" class="odp-color-swatch" style="background-color: <?= htmlspecialchars($defaultOdpMarkerColor, ENT_QUOTES, 'UTF-8'); ?>"></span></label>
                                            <select id="odp-marker-color" class="form-control" name="marker_color" required>
                                                <?php foreach ($odpMarkerColors as $color => $colorName): ?>
                                                    <option value="<?= htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>" <?= $color === $defaultOdpMarkerColor ? 'selected' : ''; ?>><?= htmlspecialchars($colorName, ENT_QUOTES, 'UTF-8'); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="form-group col-md-2">
                                            <button class="btn btn-primary btn-block" type="submit">Simpan ODP</button>
                                        </div>
                                    </div>
                                </form>
                            <?php endif; ?>

                            <h6 class="font-weight-bold text-gray-800">Daftar ODP (<?= count($odps); ?>)</h6>
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm">
                                    <thead><tr><th>Nama ODP</th><th>Latitude</th><th>Longitude</th><th>Warna pin</th><th>Splitter / Redaman Estimasi</th><th>Peta</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($odps as $odp): ?>
                                        <tr class="odp-row" data-odp-name="<?= htmlspecialchars(mb_strtolower($odp['nama'], 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>">
                                            <td><?= htmlspecialchars($odp['nama'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars((string) $odp['latitude'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars((string) $odp['longitude'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>
                                                <span class="odp-color-swatch" style="background-color: <?= htmlspecialchars($odp['marker_color'], ENT_QUOTES, 'UTF-8'); ?>"></span>
                                                <?php if (billing_can('update')): ?>
                                                    <form method="post" class="d-flex align-items-center mt-1">
                                                        <input type="hidden" name="action" value="update_odp_color">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                                        <input type="hidden" name="odp_id" value="<?= $odp['id']; ?>">
                                                        <select class="form-control form-control-sm mr-1" name="marker_color" aria-label="Pilih warna pin untuk <?= htmlspecialchars($odp['nama'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <?php foreach ($odpMarkerColors as $color => $colorName): ?>
                                                                <option value="<?= htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>" <?= $odp['marker_color'] === $color ? 'selected' : ''; ?>><?= htmlspecialchars($colorName, ENT_QUOTES, 'UTF-8'); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button type="submit" class="btn btn-outline-primary btn-sm">Simpan</button>
                                                    </form>
                                                <?php else: ?>
                                                    <?= htmlspecialchars($odpMarkerColors[$odp['marker_color']] ?? 'Warna pin', ENT_QUOTES, 'UTF-8'); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (billing_can('update')): ?>
                                                    <form method="post" class="d-flex align-items-center">
                                                        <input type="hidden" name="action" value="update_odp_splitter">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                                        <input type="hidden" name="odp_id" value="<?= $odp['id']; ?>">
                                                        <select class="form-control form-control-sm mr-2" name="splitter_ratio" aria-label="Pilih rasio splitter untuk <?= htmlspecialchars($odp['nama'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <option value="">Belum diatur</option>
                                                            <?php foreach ([2, 4, 8, 16, 32, 64] as $splitterRatio): ?>
                                                                <option value="<?= $splitterRatio; ?>" <?= $odp['splitter_ratio'] === $splitterRatio ? 'selected' : ''; ?>>1:<?= $splitterRatio; ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button type="submit" class="btn btn-outline-primary btn-sm">Simpan</button>
                                                    </form>
                                                    <small class="text-muted">
                                                        <?= $odp['splitter_ratio'] === null || !isset($splitterLossLabels[$odp['splitter_ratio']]) ? 'Estimasi redaman belum diatur.' : 'Redaman estimasi: ' . $splitterLossLabels[$odp['splitter_ratio']] . ' dB'; ?>
                                                    </small>
                                                <?php else: ?>
                                                    <?php if ($odp['splitter_ratio'] === null || !isset($splitterLossLabels[$odp['splitter_ratio']])): ?>
                                                        Belum diatur
                                                    <?php else: ?>
                                                        1:<?= $odp['splitter_ratio']; ?> · <?= $splitterLossLabels[$odp['splitter_ratio']]; ?> dB
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-nowrap">
                                                <button class="btn btn-outline-primary btn-sm focus-odp" type="button" data-odp-id="<?= $odp['id']; ?>">Lihat</button>
                                                <a class="btn btn-outline-warning btn-sm" href="optic_calculation.php?odp_id=<?= $odp['id']; ?>" title="Hitung redaman splitter ODP ini">
                                                    <i class="fas fa-calculator"></i> Hitung
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$odps): ?><tr><td class="text-center text-muted" colspan="6">Belum ada data ODP.</td></tr><?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="mapModal" tabindex="-1" role="dialog" aria-labelledby="mapModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="mapModalTitle">Peta Sebaran ODP</h5>
                    <div class="map-tools">
                        <?php if (billing_can('create')): ?>
                            <button id="odp-place-button" class="btn btn-outline-success btn-sm" type="button"><i class="fas fa-map-marker-alt"></i> Tandai lokasi ODP</button>
                        <?php endif; ?>
                        <button id="street-view-button" class="btn btn-outline-light btn-sm" type="button" disabled><i class="fas fa-street-view"></i> Street View</button>
                        <button id="measure-start-button" class="btn btn-outline-light btn-sm" type="button"><i class="fas fa-ruler"></i> Mulai ukur</button>
                        <button id="measure-finish-button" class="btn btn-success btn-sm" type="button" disabled>Selesai</button>
                        <button id="measure-undo-button" class="btn btn-outline-light btn-sm" type="button" disabled>Undo titik</button>
                        <button id="measure-clear-button" class="btn btn-outline-light btn-sm" type="button">Hapus garis</button>
                    </div>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body p-2">
                    <div class="map-tool-panel border rounded p-3 mb-2">
                        <div class="form-row">
                            <div class="form-group col-lg-5 mb-2">
                                <label for="odp-search" class="small font-weight-bold mb-1">Cari nama ODP</label>
                                <div class="input-group">
                                    <input id="odp-search" class="form-control" type="search" placeholder="Contoh: ODP Gangsalak 1">
                                    <div class="input-group-append"><button id="odp-search-button" class="btn btn-outline-primary" type="button">Cari ODP</button></div>
                                </div>
                            </div>
                            <div class="form-group col-lg-5 mb-2">
                                <label for="place-search" class="small font-weight-bold mb-1">Cari tempat di peta</label>
                                <div class="input-group">
                                    <input id="place-search" class="form-control" type="search" placeholder="Nama jalan, gedung, atau lokasi">
                                    <div class="input-group-append"><button id="place-search-button" class="btn btn-outline-primary" type="button">Cari tempat</button></div>
                                </div>
                            </div>
                            <div class="form-group col-lg-2 mb-2 d-flex align-items-end">
                                <span class="small text-muted">Ukur jarak tersedia di peta ini.</span>
                            </div>
                        </div>
                        <div id="map-search-results" class="small text-muted" role="status">Cari ODP untuk memusatkan peta atau cari tempat untuk mencari lokasi umum.</div>
                    </div>
                    <div id="map-workspace" class="map-workspace">
                        <div id="odp-map" aria-label="Peta interaktif jaringan ODP"></div>
                        <section id="street-view-panel" class="street-view-panel" aria-label="Google Street View">
                            <div class="street-view-heading">
                                <div>
                                    <strong>Street View</strong>
                                    <div id="street-view-location" class="small text-white-50">Pilih lokasi di peta</div>
                                    <div class="small text-white-50">Ketersediaan panorama tergantung cakupan Street View.</div>
                                </div>
                                <div class="compass-controls" aria-label="Arah kamera Street View">
                                    <button id="compass-left" class="btn btn-sm btn-outline-light" type="button" aria-label="Putar kamera ke kiri">↶</button>
                                    <span id="street-view-compass" title="Arah kamera">N</span>
                                    <button id="compass-right" class="btn btn-sm btn-outline-light" type="button" aria-label="Putar kamera ke kanan">↷</button>
                                    <button id="compass-north" class="btn btn-sm btn-outline-light" type="button">Utara</button>
                                    <button id="street-view-close" class="btn btn-sm btn-outline-light" type="button" aria-label="Tutup Street View" title="Tutup Street View"><i class="fas fa-times"></i></button>
                                </div>
                            </div>
                            <iframe id="street-view-frame" title="Google Street View" loading="lazy"
                                allow="fullscreen; accelerometer; gyroscope"
                                referrerpolicy="strict-origin-when-cross-origin"></iframe>
                        </section>
                    </div>
                    <div id="measure-panel" class="measure-panel">
                        <span id="measure-status" class="small font-weight-bold">Ukur jarak tersedia hanya di peta besar. Klik “Mulai ukur”, lalu klik beberapa titik di peta.</span>
                        <span id="measure-total" class="badge badge-primary">0 m</span>
                    </div>
                    <div class="map-info-bar mt-2">
                        <span>Skala: <strong id="map-scale-info">-</strong></span>
                        <span>Kamera: <strong id="map-zoom-info">-</strong></span>
                        <span>Koordinat: <strong id="map-coordinate-info">Klik peta untuk memilih lokasi</strong></span>
                        <span>Tanggal: <strong id="map-date-info"></strong></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="vendor/jquery/jquery.min.js"></script>
    <script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="vendor/jquery-easing/jquery.easing.min.js"></script>
    <script src="js/sb-admin-2.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://api.tiles.mapbox.com/mapbox.js/plugins/leaflet-omnivore/v0.3.1/leaflet-omnivore.min.js"></script>
    <script>
        const odpItems = <?= $odpJson; ?>;
        const requestedOdpId = <?= $focusOdpId; ?>;
        const defaultCenter = [3.5952, 98.6722];
        const odpById = new Map(odpItems.map(function (odp) { return [odp.id, odp]; }));
        const odpMarkers = new WeakMap();
        const searchedPlaceMarkers = new WeakMap();
        const splitterLossDb = { 2: 3.7, 4: 7.3, 8: 10.5, 16: 13.7, 32: 17.1, 64: 20.5 };
        let odpMap;
        let lastPlaceSearch = null;
        let selectedPosition = null;
        let selectedPositionName = '';
        let streetViewHeading = 0;
        let measureMode = false;
        let measurePoints = [];
        let measureLayer;
        let isPlacingOdp = false;
        let newOdpMarker;

        function createMap(elementId, zoom) {
            const layers = {
                'Satelit': L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
                    maxZoom: 19,
                    attribution: 'Tiles &copy; Esri, Maxar, Earthstar Geographics'
                }),
                'Jalan': L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; OpenStreetMap contributors'
                })
            };
            const map = L.map(elementId, { layers: [layers.Satelit] }).setView(defaultCenter, zoom);
            L.control.layers(layers, null, { position: 'topright' }).addTo(map);
            if (elementId === 'odp-map') {
                L.control.scale({ position: 'bottomleft', metric: true, imperial: false, maxWidth: 140 }).addTo(map);
            }
            return map;
        }

        function coordinateLabel(latlng) {
            return latlng.lat.toFixed(6) + ', ' + latlng.lng.toFixed(6);
        }

        function setOdpFormCoordinates(position) {
            const latitudeField = document.getElementById('odp-latitude');
            const longitudeField = document.getElementById('odp-longitude');
            if (!latitudeField || !longitudeField) return;
            latitudeField.value = position.lat.toFixed(7);
            longitudeField.value = position.lng.toFixed(7);
        }

        function createOdpMarkerIcon(color) {
            const marker = document.createElement('span');
            marker.className = 'odp-map-marker';
            marker.style.color = color;
            const glyph = document.createElement('i');
            glyph.className = 'fas fa-map-marker-alt';
            marker.appendChild(glyph);
            return L.divIcon({
                className: 'odp-map-icon',
                html: marker,
                iconSize: [32, 38],
                iconAnchor: [16, 36],
                popupAnchor: [0, -34]
            });
        }

        function setOdpPlacementMode(enabled) {
            isPlacingOdp = enabled;
            const button = document.getElementById('odp-place-button');
            if (button) button.classList.toggle('active', enabled);
            if (odpMap) odpMap.getContainer().style.cursor = enabled ? 'crosshair' : '';
            if (enabled) {
                document.getElementById('map-status').textContent = 'Klik peta untuk menaruh penanda ODP baru.';
            }
        }

        function continueToSaveOdp() {
            const nameField = document.getElementById('odp-name');
            const form = nameField && nameField.closest('form');
            $('#mapModal').one('hidden.bs.modal', function () {
                if (!form) return;
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
                nameField.focus({ preventScroll: true });
            });
            $('#mapModal').modal('hide');
        }

        function placeNewOdpMarker(position) {
            if (newOdpMarker) odpMap.removeLayer(newOdpMarker);
            newOdpMarker = L.marker(position, {
                draggable: true,
                icon: createOdpMarkerIcon(
                    (document.getElementById('odp-marker-color') || {}).value || '#e74a3b'
                )
            }).addTo(odpMap);
            const popup = document.createElement('div');
            const title = document.createElement('strong');
            title.textContent = 'Lokasi ODP baru';
            const coordinates = document.createElement('div');
            const saveButton = document.createElement('button');
            saveButton.type = 'button';
            saveButton.className = 'btn btn-sm btn-primary mt-2';
            saveButton.textContent = 'Lanjut simpan ODP';
            saveButton.addEventListener('click', continueToSaveOdp);
            popup.append(title, coordinates, saveButton);
            newOdpMarker.bindPopup(popup).openPopup();
            bindMapLabel(newOdpMarker, 'ODP baru', odpMap);

            function updateMarkedPosition() {
                const markedPosition = newOdpMarker.getLatLng();
                setSelectedPosition(markedPosition, 'Penanda ODP baru');
                setOdpFormCoordinates(markedPosition);
                coordinates.textContent = 'Lat: ' + markedPosition.lat.toFixed(7) + ', Lng: ' + markedPosition.lng.toFixed(7);
                document.getElementById('map-status').textContent = 'Penanda ODP siap disimpan. Isi nama, lalu pilih Simpan ODP.';
            }

            newOdpMarker.on('dragend', updateMarkedPosition);
            updateMarkedPosition();
        }

        function refreshMapInfo(map) {
            if (map !== odpMap) return;
            document.getElementById('map-zoom-info').textContent = 'z' + map.getZoom();
            const mapSize = map.getSize();
            const centerX = mapSize.x / 2;
            const centerY = mapSize.y / 2;
            const start = map.containerPointToLatLng([centerX - 50, centerY]);
            const end = map.containerPointToLatLng([centerX + 50, centerY]);
            const metersPer100Pixels = start.distanceTo(end);
            const scaleText = metersPer100Pixels >= 1000
                ? (metersPer100Pixels / 1000).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' km / 100 px'
                : metersPer100Pixels.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' m / 100 px';
            document.getElementById('map-scale-info').textContent = scaleText;
        }

        function setSelectedPosition(latlng, name) {
            lastPlaceSearch = null;
            selectedPosition = { lat: Number(latlng.lat), lng: Number(latlng.lng) };
            selectedPositionName = name || 'Lokasi peta';
            document.getElementById('street-view-button').disabled = false;
            document.getElementById('street-view-location').textContent = selectedPositionName;
            document.getElementById('map-coordinate-info').textContent = coordinateLabel(selectedPosition);
            if (document.getElementById('street-view-panel').classList.contains('is-open')) {
                document.getElementById('street-view-frame').src = streetViewUrl();
            }
        }

        function streetViewUrl() {
            const params = new URLSearchParams({
                layer: 'c',
                cbll: selectedPosition.lat + ',' + selectedPosition.lng,
                cbp: '11,' + streetViewHeading + ',0,0,0',
                output: 'svembed'
            });
            return 'https://maps.google.com/maps?' + params.toString();
        }

        function openStreetView() {
            if (!selectedPosition) return;
            const workspace = document.getElementById('map-workspace');
            const panel = document.getElementById('street-view-panel');
            workspace.classList.add('with-street-view');
            panel.classList.add('is-open');
            document.getElementById('street-view-frame').src = streetViewUrl();
            [odpMap, previewMap].forEach(function (map) {
                if (map) map.invalidateSize();
            });
            refreshMapInfo(odpMap);
        }

        function closeStreetView() {
            document.getElementById('street-view-panel').classList.remove('is-open');
            document.getElementById('map-workspace').classList.remove('with-street-view');
            document.getElementById('street-view-frame').removeAttribute('src');
            requestAnimationFrame(function () {
                if (!odpMap) return;
                odpMap.invalidateSize({ pan: false });
                refreshMapInfo(odpMap);
            });
        }

        function updateCompass(heading) {
            streetViewHeading = (heading + 360) % 360;
            const compass = document.getElementById('street-view-compass');
            compass.style.transform = 'rotate(' + streetViewHeading + 'deg)';
            compass.title = 'Arah kamera: ' + streetViewHeading + '°';
            if (document.getElementById('street-view-panel').classList.contains('is-open')) {
                document.getElementById('street-view-frame').src = streetViewUrl();
            }
        }

        function formatDistance(meters) {
            return meters >= 1000
                ? (meters / 1000).toLocaleString('id-ID', { maximumFractionDigits: 3 }) + ' km'
                : meters.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' m';
        }

        function updateMeasurementDrawing() {
            if (!odpMap) return;
            if (measureLayer) {
                measureLayer.clearLayers();
                if (measurePoints.length > 1) {
                    L.polyline(measurePoints, { color: '#ffc247', weight: 5, opacity: .95, interactive: false }).addTo(measureLayer);
                }
                measurePoints.forEach(function (point, index) {
                    L.circleMarker(point, {
                        radius: index === 0 || index === measurePoints.length - 1 ? 7 : 5,
                        color: '#fff',
                        weight: 2,
                        fillColor: index === 0 ? '#20c997' : '#f06b4f',
                        fillOpacity: 1,
                        interactive: false
                    }).addTo(measureLayer);
                });
            }

            let totalMeters = 0;
            for (let index = 1; index < measurePoints.length; index += 1) {
                totalMeters += measurePoints[index - 1].distanceTo(measurePoints[index]);
            }
            document.getElementById('measure-total').textContent = formatDistance(totalMeters);
            const pointCount = measurePoints.length;
            document.getElementById('measure-status').textContent = measureMode
                ? pointCount + ' titik dipilih · klik peta untuk menambah titik berikutnya'
                : pointCount > 1
                    ? pointCount + ' titik · jarak total garis: ' + formatDistance(totalMeters)
                    : 'Ukur jarak tersedia hanya di peta besar. Klik “Mulai ukur”, lalu klik beberapa titik di peta.';
            document.getElementById('measure-undo-button').disabled = pointCount === 0;
            document.getElementById('measure-finish-button').disabled = !measureMode || pointCount < 2;
        }

        function addMeasureVertex(position) {
            if (!measureMode || !odpMap) return;
            measurePoints.push(position);
            updateMeasurementDrawing();
        }

        function bindMapLabel(layer, name, map) {
            if (!name || typeof layer.bindTooltip !== 'function') return;
            const label = document.createElement('span');
            label.textContent = name;
            layer.bindTooltip(label, {
                permanent: true,
                direction: 'top',
                offset: [0, -10],
                className: 'odp-label',
                opacity: 1
            });
            const updateVisibility = function () {
                if (map.getZoom() >= 15) layer.openTooltip();
                else layer.closeTooltip();
            };
            map.on('zoomend', updateVisibility);
            updateVisibility();
        }

        function addKmlAndMarkers(map, fitToKml, isPreviewMap) {
            const sourceFiles = [
                { label: 'ASA', url: 'assets/kml/asa.kml', color: '#e74a3b' },
                { label: 'SALES', url: 'assets/kml/sales.kml', color: '#1cc88a' }
            ];
            let loadedSources = 0;
            let kmlPointCount = 0;
            let kmlPathCount = 0;
            const kmlLayers = [];
            sourceFiles.forEach(function (source) {
                const layer = omnivore.kml(source.url);
                layer.on('ready', function () {
                    kmlLayers.push(layer);
                    layer.eachLayer(function (featureLayer) {
                        const geometry = featureLayer.feature && featureLayer.feature.geometry;
                        if (!geometry) return;
                        if (geometry.type === 'Point') kmlPointCount += 1;
                        if (geometry.type === 'LineString') kmlPathCount += 1;
                    });
                    layer.eachLayer(function (featureLayer) {
                        const feature = featureLayer.feature;
                        if (!feature || !feature.geometry) return;
                        const name = String((feature.properties && feature.properties.name) || source.label);
                        if (feature.geometry.type === 'Point' && /ODP/i.test(name)) {
                            layer.removeLayer(featureLayer);
                            return;
                        }
                        bindMapLabel(featureLayer, name, map);
                        if (feature.geometry.type !== 'Point' && featureLayer.setStyle) {
                            featureLayer.setStyle({ color: source.color, weight: 3 });
                        }
                        featureLayer.on('click', function (event) {
                            const position = feature.geometry.type === 'Point' && featureLayer.getLatLng
                                ? featureLayer.getLatLng()
                                : event.latlng;
                            if (!position) return;
                            if (map === odpMap && isPlacingOdp) {
                                L.DomEvent.stopPropagation(event);
                                setOdpPlacementMode(false);
                                placeNewOdpMarker(position);
                                return;
                            }
                            setSelectedPosition(position, name);
                            if (map === odpMap && measureMode) {
                                L.DomEvent.stopPropagation(event);
                                addMeasureVertex(position);
                                return;
                            }
                            L.DomEvent.stopPropagation(event);
                            if (feature.geometry.type === 'Point') {
                                map.flyTo(position, 17);
                                if (featureLayer.getPopup && !featureLayer.getPopup()) {
                                    const popup = document.createElement('strong');
                                    popup.textContent = name;
                                    featureLayer.bindPopup(popup);
                                }
                                if (featureLayer.openPopup) featureLayer.openPopup();
                            } else {
                                map.flyTo(position, 16);
                            }
                        });
                    });
                    loadedSources += 1;
                    if (fitToKml && loadedSources === sourceFiles.length && !requestedOdpId) {
                        const bounds = L.featureGroup(kmlLayers).getBounds();
                        if (bounds.isValid()) map.fitBounds(bounds.pad(0.08));
                    }
                    if (isPreviewMap && loadedSources === sourceFiles.length) {
                        document.getElementById('kml-summary').textContent =
                            'File KML berisi ' + kmlPointCount + ' titik lokasi dan ' + kmlPathCount +
                            ' jalur. Daftar ODP untuk pelanggan berisi ' + odpItems.length + ' titik.';
                    }
                });
                layer.on('error', function () {
                    if (isPreviewMap) {
                        document.getElementById('kml-summary').textContent = 'Gagal memuat file KML ' + source.label + '.';
                    } else {
                        document.getElementById('map-status').textContent = 'Gagal memuat KML ' + source.label;
                    }
                });
                layer.addTo(map);
            });

            const markersById = new Map();
            odpItems.forEach(function (odp) {
                const marker = L.marker([odp.latitude, odp.longitude], {
                    bubblingMouseEvents: false,
                    icon: createOdpMarkerIcon(odp.marker_color)
                }).addTo(map);
                kmlLayers.push(marker);
                markersById.set(odp.id, marker);
                const popup = document.createElement('div');
                const title = document.createElement('strong');
                title.textContent = odp.nama;
                const coordinates = document.createElement('div');
                coordinates.textContent = 'Lat: ' + odp.latitude + ', Lng: ' + odp.longitude;
                popup.append(title, coordinates);
                if (odp.splitter_ratio && splitterLossDb[odp.splitter_ratio]) {
                    const attenuation = document.createElement('div');
                    attenuation.textContent = 'Splitter 1:' + odp.splitter_ratio + ', redaman estimasi ' + splitterLossDb[odp.splitter_ratio] + ' dB';
                    popup.append(attenuation);
                }
                marker.bindPopup(popup);
                bindMapLabel(marker, odp.nama, map);
                marker.on('click', function (event) {
                    L.DomEvent.stopPropagation(event);
                    if (map === odpMap && isPlacingOdp) {
                        setOdpPlacementMode(false);
                        placeNewOdpMarker(marker.getLatLng());
                        return;
                    }
                    setSelectedPosition(marker.getLatLng(), odp.nama);
                    if (map === odpMap && measureMode) {
                        addMeasureVertex(marker.getLatLng());
                        return;
                    }
                    map.flyTo(marker.getLatLng(), 17);
                    document.getElementById('map-status').textContent = 'ODP: ' + odp.nama;
                });
            });
            odpMarkers.set(map, markersById);

            map.on('click', function (event) {
                if (map === odpMap && isPlacingOdp) {
                    setOdpPlacementMode(false);
                    placeNewOdpMarker(event.latlng);
                    return;
                }
                const latitude = event.latlng.lat.toFixed(7);
                const longitude = event.latlng.lng.toFixed(7);
                document.getElementById('map-status').textContent = 'Lat: ' + latitude + ', Lng: ' + longitude;
                setSelectedPosition(event.latlng, 'Lokasi peta');
                setOdpFormCoordinates(event.latlng);

                if (map === odpMap && measureMode) addMeasureVertex(event.latlng);
            });
            map.on('mousemove', function (event) {
                if (map === odpMap) {
                    document.getElementById('map-coordinate-info').textContent = coordinateLabel(event.latlng);
                }
            });
            map.on('zoomend moveend resize', function () { refreshMapInfo(map); });
        }

        function focusOdp(odp) {
            setSelectedPosition({ lat: odp.latitude, lng: odp.longitude }, odp.nama);
            [previewMap, odpMap].forEach(function (map) {
                if (!map) return;
                const marker = odpMarkers.get(map) && odpMarkers.get(map).get(odp.id);
                if (marker) {
                    map.flyTo(marker.getLatLng(), 17);
                    marker.openPopup();
                }
            });
        }

        function showPlaceOnMap(place) {
            setSelectedPosition({ lat: place.lat, lng: place.lon }, place.name);
            lastPlaceSearch = place;
            [previewMap, odpMap].forEach(function (map) {
                if (!map) return;
                const previousMarker = searchedPlaceMarkers.get(map);
                if (previousMarker) map.removeLayer(previousMarker);
                const marker = L.marker([place.lat, place.lon], { bubblingMouseEvents: false }).addTo(map);
                const popup = document.createElement('span');
                popup.textContent = place.name;
                marker.bindPopup(popup).openPopup();
                map.flyTo([place.lat, place.lon], 16);
                searchedPlaceMarkers.set(map, marker);
            });
        }

        const previewMap = createMap('map-preview', 12);
        addKmlAndMarkers(previewMap, true, true);
        document.getElementById('map-date-info').textContent =
            new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date());

        $('#mapModal').on('shown.bs.modal', function () {
            if (!odpMap) {
                odpMap = createMap('odp-map', 13);
                addKmlAndMarkers(odpMap, true, false);
                if (requestedOdpId && odpById.has(requestedOdpId)) {
                    const target = odpById.get(requestedOdpId);
                    odpMap.setView([target.latitude, target.longitude], 17);
                    setSelectedPosition({ lat: target.latitude, lng: target.longitude }, target.nama);
                }
                if (lastPlaceSearch) showPlaceOnMap(lastPlaceSearch);
                else if (selectedPosition) odpMap.setView([selectedPosition.lat, selectedPosition.lng], 17);
            }
            odpMap.invalidateSize();
            refreshMapInfo(odpMap);
        });
        $('#mapModal').on('hidden.bs.modal', function () {
            previewMap.invalidateSize();
            setOdpPlacementMode(false);
            if (measureMode) {
                measureMode = false;
                odpMap.doubleClickZoom.enable();
                odpMap.getContainer().style.cursor = '';
                document.getElementById('measure-start-button').classList.remove('active');
                updateMeasurementDrawing();
            }
        });
        document.querySelectorAll('.focus-odp').forEach(function (button) {
            button.addEventListener('click', function () {
                const odp = odpById.get(Number(button.dataset.odpId));
                if (!odp) return;
                const focusMap = function () {
                    focusOdp(odp);
                    document.getElementById('map-status').textContent = 'ODP: ' + odp.nama;
                };
                if ($('#mapModal').hasClass('show')) {
                    focusMap();
                } else {
                    $('#mapModal').one('shown.bs.modal', focusMap);
                    $('#mapModal').modal('show');
                }
            });
        });

        const odpSearchInput = document.getElementById('odp-search');
        const odpRows = Array.from(document.querySelectorAll('.odp-row'));
        function filterOdpRows() {
            const query = odpSearchInput.value.trim().toLocaleLowerCase('id-ID');
            odpRows.forEach(function (row) {
                row.classList.toggle('d-none', query !== '' && !row.dataset.odpName.includes(query));
            });
            document.getElementById('map-search-results').textContent =
                query === '' ? 'Cari ODP untuk memusatkan peta atau cari tempat untuk mencari lokasi umum.' : 'Daftar ODP difilter sesuai pencarian.';
        }
        odpSearchInput.addEventListener('input', filterOdpRows);
        document.getElementById('odp-search-button').addEventListener('click', function () {
            filterOdpRows();
            const query = odpSearchInput.value.trim().toLocaleLowerCase('id-ID');
            if (query === '') {
                document.getElementById('map-search-results').textContent = 'Masukkan nama ODP yang ingin dicari.';
                return;
            }
            const match = odpItems.find(function (odp) { return odp.nama.toLocaleLowerCase('id-ID').includes(query); });
            if (!match) {
                document.getElementById('map-search-results').textContent = 'Nama ODP tidak ditemukan.';
                return;
            }
            focusOdp(match);
            document.getElementById('map-search-results').textContent = 'Peta diarahkan ke ' + match.nama + '.';
        });
        odpSearchInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                document.getElementById('odp-search-button').click();
            }
        });

        const placeSearchInput = document.getElementById('place-search');
        const placeSearchButton = document.getElementById('place-search-button');
        async function searchMapPlace() {
            const query = placeSearchInput.value.trim();
            const resultContainer = document.getElementById('map-search-results');
            if (query.length < 2) {
                resultContainer.textContent = 'Ketik minimal dua karakter untuk mencari tempat.';
                return;
            }
            placeSearchButton.disabled = true;
            resultContainer.textContent = 'Sedang mencari tempat...';
            try {
                const response = await fetch('https://photon.komoot.io/api/?q=' + encodeURIComponent(query) + '&limit=5&lang=id');
                if (!response.ok) throw new Error('Layanan pencarian tempat sedang tidak tersedia.');
                const data = await response.json();
                resultContainer.replaceChildren();
                if (!Array.isArray(data.features) || data.features.length === 0) {
                    resultContainer.textContent = 'Tempat tidak ditemukan. Coba kata pencarian lain.';
                    return;
                }
                const results = document.createElement('div');
                results.className = 'd-flex flex-wrap mt-2';
                data.features.forEach(function (feature) {
                    const properties = feature.properties || {};
                    const placeName = [properties.name, properties.street, properties.city, properties.state]
                        .filter(Boolean).join(', ');
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'btn btn-sm btn-outline-secondary mr-2 mb-2';
                    button.textContent = placeName || 'Lokasi peta';
                    button.addEventListener('click', function () {
                        showPlaceOnMap({
                            name: placeName || 'Lokasi peta',
                            lon: Number(feature.geometry.coordinates[0]),
                            lat: Number(feature.geometry.coordinates[1])
                        });
                        resultContainer.firstChild.textContent = 'Peta diarahkan ke ' + (placeName || 'lokasi pilihan') + '.';
                    });
                    results.appendChild(button);
                });
                const heading = document.createElement('div');
                heading.textContent = 'Pilih hasil pencarian:';
                resultContainer.append(heading, results);
            } catch (error) {
                resultContainer.textContent = error instanceof Error ? error.message : 'Pencarian tempat gagal.';
            } finally {
                placeSearchButton.disabled = false;
            }
        }
        placeSearchButton.addEventListener('click', searchMapPlace);
        placeSearchInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                searchMapPlace();
            }
        });

        const odpPlaceButton = document.getElementById('odp-place-button');
        if (odpPlaceButton) {
            odpPlaceButton.addEventListener('click', function () {
                if (!odpMap) return;
                if (measureMode) {
                    measureMode = false;
                    odpMap.doubleClickZoom.enable();
                    odpMap.getContainer().style.cursor = '';
                    document.getElementById('measure-start-button').classList.remove('active');
                    updateMeasurementDrawing();
                }
                setOdpPlacementMode(!isPlacingOdp);
            });
        }
        const odpMarkerColorInput = document.getElementById('odp-marker-color');
        if (odpMarkerColorInput) {
            odpMarkerColorInput.addEventListener('change', function () {
                document.getElementById('odp-marker-color-preview').style.backgroundColor = this.value;
                if (newOdpMarker) newOdpMarker.setIcon(createOdpMarkerIcon(this.value));
            });
        }

        document.getElementById('street-view-button').addEventListener('click', openStreetView);
        document.getElementById('street-view-close').addEventListener('click', closeStreetView);
        document.getElementById('compass-left').addEventListener('click', function () {
            updateCompass(streetViewHeading - 45);
        });
        document.getElementById('compass-right').addEventListener('click', function () {
            updateCompass(streetViewHeading + 45);
        });
        document.getElementById('compass-north').addEventListener('click', function () {
            updateCompass(0);
        });

        document.getElementById('measure-start-button').addEventListener('click', function () {
            if (!odpMap) return;
            setOdpPlacementMode(false);
            if (measureLayer) odpMap.removeLayer(measureLayer);
            measurePoints = [];
            measureLayer = L.layerGroup().addTo(odpMap);
            measureMode = true;
            odpMap.doubleClickZoom.disable();
            odpMap.getContainer().style.cursor = 'crosshair';
            document.getElementById('measure-panel').classList.add('active');
            this.classList.add('active');
            updateMeasurementDrawing();
        });
        document.getElementById('measure-finish-button').addEventListener('click', function () {
            if (!measureMode || measurePoints.length < 2) return;
            measureMode = false;
            odpMap.doubleClickZoom.enable();
            odpMap.getContainer().style.cursor = '';
            document.getElementById('measure-start-button').classList.remove('active');
            updateMeasurementDrawing();
        });
        document.getElementById('measure-undo-button').addEventListener('click', function () {
            if (!measurePoints.length) return;
            measurePoints.pop();
            updateMeasurementDrawing();
        });
        document.getElementById('measure-clear-button').addEventListener('click', function () {
            measureMode = false;
            measurePoints = [];
            if (measureLayer && odpMap) odpMap.removeLayer(measureLayer);
            measureLayer = null;
            if (odpMap) {
                odpMap.doubleClickZoom.enable();
                odpMap.getContainer().style.cursor = '';
            }
            document.getElementById('measure-start-button').classList.remove('active');
            document.getElementById('measure-panel').classList.remove('active');
            updateMeasurementDrawing();
        });
    </script>
</body>
</html>
