<?php
# Form edit pelanggan, termasuk mengganti pilihan ODP dan file KTP.
require_once __DIR__ . '/auth.php';

$conn = mysqli_connect("localhost", "root", "maruto33", "billing_asa");

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

$id = $_GET["id"] ?? "";

if ($id === "") {
    header("Location: tables.php");
    exit;
}

$result = mysqli_query($conn, 'SELECT * FROM datapelangganasa WHERE id = ' . (int) $id . billing_data_scope_sql());
$data = mysqli_fetch_assoc($result);

if (!$data) {
    echo "
        <script>
            alert('Data tidak ditemukan!');
            document.location.href = 'tables.php';
        </script>
    ";
    exit;
}

$odpResult = mysqli_query($conn, 'SELECT id, nama FROM odp WHERE 1=1' . billing_odp_scope_sql() . ' ORDER BY nama');
if (!$odpResult) {
    http_response_code(500);
    die('Gagal mengambil daftar ODP: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
$odpOptions = [];
while ($odpRow = mysqli_fetch_assoc($odpResult)) {
    $odpOptions[] = $odpRow;
}

$message = "";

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

    $query = "UPDATE datapelangganasa SET nama = NULLIF(?, ''), notlp = NULLIF(?, ''), alamat = NULLIF(?, ''), paket = NULLIF(?, ''), tanggal_pemasangan = NULLIF(?, ''), odp_id = NULLIF(?, 0), ktp_storage_key = COALESCE(?, ktp_storage_key), ktp_original_name = COALESCE(?, ktp_original_name) WHERE id = ?" . billing_data_scope_sql();
    $stmt = $message === '' ? mysqli_prepare($conn, $query) : false;

    if ($stmt) {
        $odpIdForUpdate = $odpId ?? 0;
        $ktpStorageKey = $ktpUpload['storage_key'];
        $ktpOriginalName = $ktpUpload['original_name'];
        mysqli_stmt_bind_param($stmt, "sssssissi", $nama, $notlp, $alamat, $paket, $tanggal_pemasangan, $odpIdForUpdate, $ktpStorageKey, $ktpOriginalName, $id);

        if (mysqli_stmt_execute($stmt)) {
            if ($ktpStorageKey !== null && !empty($data['ktp_storage_key']) && !billing_delete_unused_ktp_upload($conn, $data['ktp_storage_key'])) {
                error_log('Unable to remove previous KTP upload for customer ' . (int) $id);
            }
            echo "
                    <script>
                        alert('Data pelanggan berhasil diperbarui!');
                        document.location.href = 'tables.php';
                    </script>
                ";
            exit;
        } else {
            $message = "Data gagal diperbarui: " . mysqli_stmt_error($stmt);
            if ($ktpStorageKey !== null) {
                billing_delete_ktp_upload($ktpStorageKey);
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

    <title>ASA - Ubah Pelanggan</title>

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
                            <h6 class="m-0 font-weight-bold text-primary">Edit Data Pelanggan</h6>
                        </div>
                        <div class="card-body">
                            <?php if ($message !== ""): ?>
                                <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>

                            <form method="POST" action="" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="form-group">
                                    <label for="nama">Nama</label>
                                    <input type="text" class="form-control" id="nama" name="nama" value="<?php echo htmlspecialchars($data['nama'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>

                                <div class="form-group">
                                    <label for="notlp">Nomor Telepon</label>
                                    <input type="text" class="form-control" id="notlp" name="notlp" value="<?php echo htmlspecialchars((string) ($data['notlp'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                                </div>

                                <div class="form-group">
                                    <label for="alamat">Alamat</label>
                                    <textarea class="form-control" id="alamat" name="alamat" rows="4"><?php echo htmlspecialchars($data['alamat'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                                </div>

                                <div class="form-group">
                                    <label for="paket">Paket</label>
                                    <input type="text" class="form-control" id="paket" name="paket" value="<?php echo htmlspecialchars($data['paket'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>

                                <div class="form-group">
                                    <label for="tanggal_pemasangan">Tanggal Pemasangan</label>
                                    <input type="date" class="form-control date-picker-input" id="tanggal_pemasangan" name="tanggal_pemasangan" value="<?php echo htmlspecialchars($data['tanggal_pemasangan'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>

                                <div class="form-group">
                                    <label for="odp_id">ODP</label>
                                    <select class="form-control" id="odp_id" name="odp_id">
                                        <option value="">Belum ditentukan</option>
                                        <?php foreach ($odpOptions as $odpOption): ?>
                                            <option value="<?= (int) $odpOption['id']; ?>" <?= (string) ($_POST['odp_id'] ?? $data['odp_id'] ?? '') === (string) $odpOption['id'] ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($odpOption['nama'], ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="ktp">File KTP</label>
                                    <?php if (!empty($data['ktp_original_name'])): ?>
                                        <div class="small text-muted mb-2">File saat ini: <?= htmlspecialchars($data['ktp_original_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                    <input type="file" class="form-control-file" id="ktp" name="ktp" accept=".jpg,.jpeg,.png,.webp,.pdf">
                                    <small class="form-text text-muted">Pilih file baru jika ingin mengganti. Format JPG, PNG, WEBP, atau PDF; maksimal 5 MB.</small>
                                </div>

                                <button type="submit" class="btn btn-primary">Update</button>
                                <a href="tables.php" class="btn btn-secondary">Batal</a>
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
