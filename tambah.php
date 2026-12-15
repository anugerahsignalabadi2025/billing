<?php
# Form tambah pelanggan, termasuk pilihan ODP dan unggah file KTP.
require_once __DIR__ . '/auth.php';

$conn = mysqli_connect("localhost", "root", "maruto33", "billing_asa"); 

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

$message = "";
$odpResult = mysqli_query($conn, 'SELECT id, nama FROM odp WHERE 1=1' . billing_odp_scope_sql() . ' ORDER BY nama');
if (!$odpResult) {
    http_response_code(500);
    die('Gagal mengambil daftar ODP: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
$odpOptions = [];
while ($odpRow = mysqli_fetch_assoc($odpResult)) {
    $odpOptions[] = $odpRow;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals(
        $_SESSION['csrf_token'] ?? '',
        is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : ''
    )) {
        $message = 'Permintaan tidak valid. Muat ulang halaman dan coba lagi.';
    }

    $nama = trim($_POST["nama"] ?? "");
    $notlp = trim($_POST["notlp"] ?? "");
    $alamat = trim($_POST["alamat"] ?? "");
    $paket = trim($_POST["paket"] ?? "");
    $tanggal_pemasangan = trim($_POST["tanggal_pemasangan"] ?? "");
    $postedOdpId = trim((string) ($_POST["odp_id"] ?? ''));
    $odpId = null;
    if ($postedOdpId !== '') {
        $validatedOdpId = filter_var($postedOdpId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($validatedOdpId === false) {
            $message = 'Pilihan ODP tidak valid.';
        } else {
            $odpId = $validatedOdpId;
        }
    }
    if ($odpId !== null) {
        $checkOdp = mysqli_prepare($conn, 'SELECT id FROM odp WHERE id = ?' . billing_odp_scope_sql());
        if (!$checkOdp) {
            http_response_code(500);
            die('Gagal memeriksa ODP: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
        }
        mysqli_stmt_bind_param($checkOdp, 'i', $odpId);
        if (!mysqli_stmt_execute($checkOdp)) {
            $error = mysqli_stmt_error($checkOdp);
            mysqli_stmt_close($checkOdp);
            http_response_code(500);
            die('Gagal memeriksa ODP: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
        }
        $checkResult = mysqli_stmt_get_result($checkOdp);
        if (!$checkResult) {
            $error = mysqli_stmt_error($checkOdp);
            mysqli_stmt_close($checkOdp);
            http_response_code(500);
            die('Gagal membaca pemeriksaan ODP: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
        }
        if (mysqli_num_rows($checkResult) === 0) {
            mysqli_stmt_close($checkOdp);
            $message = 'ODP yang dipilih tidak tersedia.';
        } else {
            mysqli_stmt_close($checkOdp);
        }
    }

    $ktpUpload = $message === '' ? billing_save_ktp_upload($_FILES['ktp'] ?? null) : ['storage_key' => null, 'original_name' => null, 'error' => null];
    if ($ktpUpload['error'] !== null) {
        $message = $ktpUpload['error'];
    }

    $query = "INSERT INTO datapelangganasa (nama, notlp, alamat, paket, tanggal_pemasangan, odp_id, ktp_storage_key, ktp_original_name, owner_admin_id) VALUES (NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, 0), ?, ?, " . billing_data_owner_sql_value() . ')';
    $stmt = $message === '' ? mysqli_prepare($conn, $query) : false;

    if ($stmt) {
        $odpIdForInsert = $odpId ?? 0;
        $ktpStorageKey = $ktpUpload['storage_key'];
        $ktpOriginalName = $ktpUpload['original_name'];
        mysqli_stmt_bind_param($stmt, "sssssiss", $nama, $notlp, $alamat, $paket, $tanggal_pemasangan, $odpIdForInsert, $ktpStorageKey, $ktpOriginalName);

        if (mysqli_stmt_execute($stmt)) {
            header("Location: tables.php");
            exit;
        } else {
            $message = "Data gagal ditambahkan: " . mysqli_stmt_error($stmt);
            if ($ktpUpload['storage_key'] !== null) {
                billing_delete_ktp_upload($ktpUpload['storage_key']);
            }
        }

        mysqli_stmt_close($stmt);
    } elseif ($message === '') {
        $message = "Query gagal dipersiapkan: " . mysqli_error($conn);
        if ($ktpUpload['storage_key'] !== null) {
            billing_delete_ktp_upload($ktpUpload['storage_key']);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="description" content="">
    <meta name="author" content="">

    <title>Tambah Pelanggan</title>

    <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,300,300i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">
    <link href="css/sb-admin-2.min.css" rel="stylesheet">
    <link href="css/responsive-admin.css" rel="stylesheet">
    <link href="css/form-inputs.css" rel="stylesheet">
</head>

<body id="page-top">
    <div id="wrapper">
        <ul class="navbar-nav bg-gradient-primary sidebar sidebar-dark accordion" id="accordionSidebar">
            <a class="sidebar-brand d-flex align-items-center justify-content-center" href="index.php">
                <div class="sidebar-brand-icon rotate-n-15"></div>
                <div class="sidebar-brand-text mx-3">ASA</div>
            </a>

            <hr class="sidebar-divider my-0">

            <li class="nav-item">
                <a class="nav-link" href="index.php">
                    <i class="fas fa-fw fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
            </li>

            <li class="nav-item active">
                <a class="nav-link" href="tables.php">
                    <i class="fas fa-fw fa-table"></i>
                    <span>Daftar Pelanggan</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="odp.php">
                    <i class="fas fa-fw fa-sitemap"></i>
                    <span>ODP</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="acs.php">
                    <i class="fas fa-fw fa-server"></i>
                    <span>ACS</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="database.php">
                    <i class="fas fa-fw fa-database"></i>
                    <span>Database</span>
                </a>
            </li>
            <?php include __DIR__ . '/admin_menu.php'; ?>
        </ul>

        <div id="content-wrapper" class="d-flex flex-column">
            <div id="content">
                <nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 static-top shadow">
                    <button id="sidebarToggleTop" class="btn btn-link d-lg-none rounded-circle mr-3" aria-label="Buka atau tutup menu">
                        <i class="fa fa-bars"></i>
                    </button>
                    <ul class="navbar-nav ml-auto">
                        <li class="nav-item dropdown no-arrow">
                            <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <span class="mr-2 d-none d-lg-inline text-gray-600 small"><?= htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); ?></span>
                                <img class="img-profile rounded-circle" src="img/undraw_profile.svg">
                            </a>
                        </li>
                    </ul>
                </nav>

                <div class="container-fluid">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3">
                            <h6 class="m-0 font-weight-bold text-primary">Tambah Pelanggan</h6>
                        </div>
                        <div class="card-body">
                            <?php if ($message !== ""): ?>
                                <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>

                            <form method="POST" action="" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="form-group">
                                    <label for="nama">Nama</label>
                                    <input type="text" class="form-control" id="nama" name="nama" placeholder="Masukkan nama pelanggan (opsional)">
                                </div>

                                <div class="form-group">
                                    <label for="notlp">Nomor Telepon</label>
                                    <input type="text" class="form-control" id="notlp" name="notlp" placeholder="Masukkan nomor telepon (opsional)">
                                </div>

                                <div class="form-group">
                                    <label for="alamat">Alamat</label>
                                    <textarea class="form-control" id="alamat" name="alamat" rows="4" placeholder="Masukkan alamat (opsional)"></textarea>
                                </div>

                                <div class="form-group">
                                    <label for="paket">Paket</label>
                                    <input type="text" class="form-control" id="paket" name="paket" placeholder="Masukkan jenis paket (opsional)">
                                </div>

                                <div class="form-group">
                                    <label for="tanggal_pemasangan">Tanggal Pemasangan</label>
                                    <input type="date" class="form-control date-picker-input" id="tanggal_pemasangan" name="tanggal_pemasangan">
                                </div>

                                <div class="form-group">
                                    <label for="odp_id">ODP</label>
                                    <select class="form-control" id="odp_id" name="odp_id">
                                        <option value="">Belum ditentukan</option>
                                        <?php foreach ($odpOptions as $odpOption): ?>
                                            <option value="<?= (int) $odpOption['id']; ?>" <?= (string) ($_POST['odp_id'] ?? '') === (string) $odpOption['id'] ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($odpOption['nama'], ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="ktp">File KTP</label>
                                    <input type="file" class="form-control-file" id="ktp" name="ktp" accept=".jpg,.jpeg,.png,.webp,.pdf">
                                    <small class="form-text text-muted">Format JPG, PNG, WEBP, atau PDF; maksimal 5 MB. Tabel hanya menampilkan nama file.</small>
                                </div>

                                <button type="submit" class="btn btn-primary">Simpan</button>
                                <a href="tables.php" class="btn btn-secondary">Kembali</a>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <footer class="sticky-footer bg-white">
                <div class="container my-auto">
                    <div class="copyright text-center my-auto">
                        <span>Copyright &copy; Anugerah Signal Abadi 2026</span>
                    </div>
                </div>
            </footer>
        </div>
    </div>

    <script src="vendor/jquery/jquery.min.js"></script>
    <script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="vendor/jquery-easing/jquery.easing.min.js"></script>
    <script src="js/sb-admin-2.js"></script>
    <script src="js/form-inputs.js"></script>
</body>

</html> 
