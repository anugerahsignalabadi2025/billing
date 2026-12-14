<?php
# untuk mengelola data penjualan
require_once __DIR__ . '/auth.php';

$conn = billing_db_connect();
billing_prepare_sales_referrals($conn);

$isSalesAccount = ($_SESSION['account_type'] ?? 'admin') === 'sales';
$currentAdminId = (int) ($_SESSION['admin_user_id'] ?? 0);
$csrfToken = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['csrf_token'] = $csrfToken;
$message = isset($_GET['saved']) ? 'Data pelanggan referral berhasil disimpan.' : '';
$messageType = 'success';
$editReferral = null;
$formValues = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($isSalesAccount) {
        http_response_code(403);
        die('Akun sales hanya dapat melihat data pelanggan referral.');
    }

    $action = $_POST['action'] ?? '';
    if (!hash_equals($csrfToken, is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '')) {
        $message = 'Permintaan tidak valid. Muat ulang halaman dan coba lagi.';
        $messageType = 'danger';
    } elseif ($action === 'save') {
        $id = filter_var($_POST['id'] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $salesAdminIdInput = trim(is_string($_POST['sales_admin_id'] ?? null) ? $_POST['sales_admin_id'] : '');
        $salesAdminId = $salesAdminIdInput === ''
            ? null
            : filter_var($salesAdminIdInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $nama = trim(is_string($_POST['nama'] ?? null) ? $_POST['nama'] : '');
        $notlp = trim(is_string($_POST['notlp'] ?? null) ? $_POST['notlp'] : '');
        $alamat = trim(is_string($_POST['alamat'] ?? null) ? $_POST['alamat'] : '');
        $paket = trim(is_string($_POST['paket'] ?? null) ? $_POST['paket'] : '');
        $komisiInput = trim(is_string($_POST['komisi'] ?? null) ? $_POST['komisi'] : '');
        $formValues = [
            'id' => $id,
            'sales_admin_id' => $salesAdminIdInput,
            'nama' => $nama,
            'notlp' => $notlp,
            'alamat' => $alamat,
            'paket' => $paket,
            'komisi' => $komisiInput,
        ];

        if ($id === false || $salesAdminId === false || strlen($nama) > 150 ||
            strlen($notlp) > 50 || strlen($alamat) > 5000 || strlen($paket) > 100 ||
            ($komisiInput !== '' && (!is_numeric($komisiInput) || (float) $komisiInput < 0))) {
            http_response_code(400);
            $message = 'Pastikan panjang data sesuai batas dan komisi berupa angka nol atau lebih.';
            $messageType = 'danger';
        } else {
            if ($salesAdminId === null) {
                $defaultSalesResult = mysqli_query($conn, "SELECT id FROM app_admin_users WHERE username = 'zaka' AND account_type = 'sales' AND is_active = 1 LIMIT 1");
                if (!$defaultSalesResult) {
                    http_response_code(500);
                    die('Gagal mencari akun sales tujuan: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
                }
                $defaultSales = mysqli_fetch_assoc($defaultSalesResult);
                $salesAdminId = $defaultSales ? (int) $defaultSales['id'] : null;
            }
            if ($salesAdminId === null) {
                http_response_code(400);
                $message = 'Pilih akun sales tujuan.';
                $messageType = 'danger';
            } else {
            $agentStmt = mysqli_prepare($conn, "SELECT id FROM app_admin_users WHERE id = ? AND account_type = 'sales' AND is_active = 1");
            if (!$agentStmt) {
                http_response_code(500);
                die('Gagal menyiapkan pemeriksaan akun sales: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
            }
            mysqli_stmt_bind_param($agentStmt, 'i', $salesAdminId);
            if (!mysqli_stmt_execute($agentStmt)) {
                $error = mysqli_stmt_error($agentStmt);
                mysqli_stmt_close($agentStmt);
                http_response_code(500);
                die('Gagal memeriksa akun sales: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
            }
            $agent = mysqli_fetch_assoc(mysqli_stmt_get_result($agentStmt));
            mysqli_stmt_close($agentStmt);

            if (!$agent) {
                http_response_code(400);
                $message = 'Akun sales tidak ditemukan atau sedang nonaktif.';
                $messageType = 'danger';
            } elseif ($id > 0) {
                $query = 'UPDATE sales_referrals SET sales_admin_id = ?, nama = ?, notlp = NULLIF(?, \'\'), alamat = NULLIF(?, \'\'), paket = NULLIF(?, \'\'), komisi = NULLIF(?, \'\') WHERE id = ?';
                if (empty($_SESSION['is_superadmin'])) {
                    $query .= ' AND created_by_admin_id = ?';
                }
                $stmt = mysqli_prepare($conn, $query);
                if (!$stmt) {
                    http_response_code(500);
                    die('Gagal menyiapkan perubahan pelanggan referral: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
                }
                if (empty($_SESSION['is_superadmin'])) {
                    mysqli_stmt_bind_param($stmt, 'isssssii', $salesAdminId, $nama, $notlp, $alamat, $paket, $komisiInput, $id, $currentAdminId);
                } else {
                    mysqli_stmt_bind_param($stmt, 'isssssi', $salesAdminId, $nama, $notlp, $alamat, $paket, $komisiInput, $id);
                }
                if (!mysqli_stmt_execute($stmt)) {
                    $error = mysqli_stmt_error($stmt);
                    mysqli_stmt_close($stmt);
                    http_response_code(500);
                    die('Gagal memperbarui pelanggan referral: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
                }
                mysqli_stmt_close($stmt);
                header('Location: sales.php?saved=1');
                exit;
            } else {
                $createdByAdminId = !empty($_SESSION['is_superadmin']) ? null : $currentAdminId;
                $stmt = mysqli_prepare($conn, 'INSERT INTO sales_referrals (sales_admin_id, created_by_admin_id, nama, notlp, alamat, paket, komisi) VALUES (?, ?, ?, NULLIF(?, \'\'), NULLIF(?, \'\'), NULLIF(?, \'\'), NULLIF(?, \'\'))');
                if (!$stmt) {
                    http_response_code(500);
                    die('Gagal menyiapkan pelanggan referral: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
                }
                mysqli_stmt_bind_param($stmt, 'iisssss', $salesAdminId, $createdByAdminId, $nama, $notlp, $alamat, $paket, $komisiInput);
                if (!mysqli_stmt_execute($stmt)) {
                    $error = mysqli_stmt_error($stmt);
                    mysqli_stmt_close($stmt);
                    http_response_code(500);
                    die('Gagal menyimpan pelanggan referral: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
                }
                mysqli_stmt_close($stmt);
                header('Location: sales.php?saved=1');
                exit;
            }
            }
        }
    } elseif ($action === 'delete') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            http_response_code(400);
            $message = 'Data pelanggan referral yang dipilih tidak valid.';
            $messageType = 'danger';
        } else {
            $query = 'DELETE FROM sales_referrals WHERE id = ?';
            if (empty($_SESSION['is_superadmin'])) {
                $query .= ' AND created_by_admin_id = ?';
            }
            $stmt = mysqli_prepare($conn, $query);
            if (!$stmt) {
                http_response_code(500);
                die('Gagal menyiapkan penghapusan pelanggan referral: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
            }
            if (empty($_SESSION['is_superadmin'])) {
                mysqli_stmt_bind_param($stmt, 'ii', $id, $currentAdminId);
            } else {
                mysqli_stmt_bind_param($stmt, 'i', $id);
            }
            if (!mysqli_stmt_execute($stmt)) {
                $error = mysqli_stmt_error($stmt);
                mysqli_stmt_close($stmt);
                http_response_code(500);
                die('Gagal menghapus pelanggan referral: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
            }
            $deleted = mysqli_stmt_affected_rows($stmt);
            mysqli_stmt_close($stmt);
            if ($deleted !== 1) {
                http_response_code(404);
                $message = 'Data tidak ditemukan atau bukan data yang dapat Anda kelola.';
                $messageType = 'danger';
            } else {
                header('Location: sales.php?saved=1');
                exit;
            }
        }
    }
}

$salesUsers = [];
$defaultSalesUserId = 0;
$salesUsersResult = mysqli_query($conn, "SELECT id, username FROM app_admin_users WHERE account_type = 'sales' AND is_active = 1 ORDER BY username");
if (!$salesUsersResult) {
    http_response_code(500);
    die('Gagal mengambil daftar akun sales: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
while ($salesUser = mysqli_fetch_assoc($salesUsersResult)) {
    $salesUsers[] = $salesUser;
    if ($salesUser['username'] === 'zaka') {
        $defaultSalesUserId = (int) $salesUser['id'];
    }
}

if (!$isSalesAccount && isset($_GET['edit'])) {
    $editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $query = 'SELECT id, sales_admin_id, nama, notlp, alamat, paket, komisi FROM sales_referrals WHERE id = ?';
    if (empty($_SESSION['is_superadmin'])) {
        $query .= ' AND created_by_admin_id = ?';
    }
    $stmt = $editId ? mysqli_prepare($conn, $query) : false;
    if (!$stmt) {
        http_response_code($editId ? 500 : 400);
        die($editId ? 'Gagal menyiapkan data referral.' : 'Data referral tidak valid.');
    }
    if (empty($_SESSION['is_superadmin'])) {
        mysqli_stmt_bind_param($stmt, 'ii', $editId, $currentAdminId);
    } else {
        mysqli_stmt_bind_param($stmt, 'i', $editId);
    }
    if (!mysqli_stmt_execute($stmt)) {
        $error = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        http_response_code(500);
        die('Gagal mengambil data referral: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
    }
    $editReferral = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$editReferral) {
        http_response_code(404);
        die('Data referral tidak ditemukan.');
    }
}

$referralSql = "SELECT r.id, r.sales_admin_id, r.created_by_admin_id, r.nama, r.notlp, r.alamat, r.paket, r.komisi, s.username AS sales_username
    FROM sales_referrals r
    INNER JOIN app_admin_users s ON s.id = r.sales_admin_id";
if ($isSalesAccount) {
    $referralSql .= ' WHERE r.sales_admin_id = ' . $currentAdminId;
} elseif (empty($_SESSION['is_superadmin'])) {
    $referralSql .= ' WHERE r.created_by_admin_id = ' . $currentAdminId;
}
$referralSql .= ' ORDER BY r.created_at DESC, r.id DESC';
$referralResult = mysqli_query($conn, $referralSql);
if (!$referralResult) {
    http_response_code(500);
    die('Gagal mengambil daftar pelanggan referral: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
$referrals = [];
$totalCommission = 0;
while ($referral = mysqli_fetch_assoc($referralResult)) {
    $referrals[] = $referral;
    $totalCommission += (float) ($referral['komisi'] ?? 0);
}

$isAdmin = !$isSalesAccount;
$canCreate = $isAdmin && billing_can('create');
$canUpdate = $isAdmin && billing_can('update');
$canDelete = $isAdmin && billing_can('delete');
$isEditing = (int) ($formValues['id'] ?? $editReferral['id'] ?? 0) > 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>ASA - Pelanggan Sales</title>
    <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,300,300i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">
    <link href="css/sb-admin-2.min.css" rel="stylesheet">
    <link href="css/responsive-admin.css" rel="stylesheet">
    <link href="css/form-inputs.css" rel="stylesheet">
</head>
<body id="page-top">
    <div id="wrapper">
        <ul class="navbar-nav bg-gradient-primary sidebar sidebar-dark accordion" id="accordionSidebar">
            <a class="sidebar-brand d-flex align-items-center justify-content-center" href="<?= $isSalesAccount ? 'sales.php' : 'dashboard.php'; ?>">
                <div class="sidebar-brand-text mx-3">ASA</div>
            </a>
            <hr class="sidebar-divider my-0">
            <?php if ($isSalesAccount): ?>
                <li class="nav-item active"><a class="nav-link" href="sales.php"><i class="fas fa-fw fa-users"></i><span>Pelanggan</span></a></li>
            <?php else: ?>
                <li class="nav-item"><a class="nav-link" href="dashboard.php"><i class="fas fa-fw fa-tachometer-alt"></i><span>Dashboard</span></a></li>
                <li class="nav-item"><a class="nav-link" href="tables.php"><i class="fas fa-fw fa-table"></i><span>Daftar Pelanggan</span></a></li>
                <hr class="sidebar-divider d-none d-md-block">
                <li class="nav-item"><a class="nav-link" href="omset.php"><i class="fas fa-fw fa-wallet"></i><span>Omset</span></a></li>
                <li class="nav-item"><a class="nav-link" href="pengeluaran_tetap.php"><i class="fas fa-fw fa-money-bill"></i><span>Pengeluaran Tetap</span></a></li>
                <li class="nav-item"><a class="nav-link" href="pengeluaran_takterduga.php"><i class="fas fa-fw fa-receipt"></i><span>Pengeluaran Takterduga</span></a></li>
                <?php include __DIR__ . '/admin_menu.php'; ?>
            <?php endif; ?>
        </ul>

        <div id="content-wrapper" class="d-flex flex-column">
            <div id="content">
                <nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 static-top shadow">
                    <button id="sidebarToggleTop" class="btn btn-link d-lg-none rounded-circle mr-3" aria-label="Buka atau tutup menu">
                        <i class="fa fa-bars"></i>
                    </button>
                    <span class="text-gray-600"><?= htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); ?></span>
                    <ul class="navbar-nav ml-auto"><li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li></ul>
                </nav>
                <div class="container-fluid">
                    <h1 class="h3 mb-4 text-gray-800">Pelanggan Referral<?= $isSalesAccount ? '' : ' Sales'; ?></h1>
                    <?php if ($message !== ''): ?><div class="alert alert-<?= $messageType; ?>" role="alert"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>

                    <?php if ($isAdmin && ($canCreate || ($canUpdate && $isEditing))): ?>
                        <div class="card shadow mb-4">
                            <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?= $isEditing ? 'Ubah Pelanggan Referral' : 'Kirim Pelanggan ke Sales'; ?></h6></div>
                            <div class="card-body">
                                <p class="text-muted">Semua kolom boleh dikosongkan. Isi komisi sesuai nominal yang disepakati dengan sales.</p>
                                <?php if (!$salesUsers): ?>
                                    <div class="alert alert-warning mb-0">Belum ada akun sales aktif. Buat akun sales terlebih dahulu melalui Kelola Admin.</div>
                                <?php else: ?>
                                    <form method="post">
                                        <input type="hidden" name="action" value="save">
                                        <input type="hidden" name="id" value="<?= (int) ($formValues['id'] ?? $editReferral['id'] ?? 0); ?>">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                        <div class="form-group">
                                            <label for="sales_admin_id">Kirim ke akun sales</label>
                                            <select class="form-control" id="sales_admin_id" name="sales_admin_id">
                                                <option value="">Pilih sales</option>
                                                <?php foreach ($salesUsers as $salesUser): ?>
                                                    <option value="<?= (int) $salesUser['id']; ?>" <?= (int) ($formValues['sales_admin_id'] ?? $editReferral['sales_admin_id'] ?? $defaultSalesUserId) === (int) $salesUser['id'] ? 'selected' : ''; ?>><?= htmlspecialchars($salesUser['username'], ENT_QUOTES, 'UTF-8'); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="form-group"><label for="nama">Nama</label><input class="form-control" id="nama" name="nama" maxlength="150" value="<?= htmlspecialchars($formValues['nama'] ?? $editReferral['nama'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
                                        <div class="form-group"><label for="notlp">No. Telepon</label><input class="form-control" id="notlp" name="notlp" maxlength="50" value="<?= htmlspecialchars($formValues['notlp'] ?? $editReferral['notlp'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
                                        <div class="form-group"><label for="alamat">Alamat</label><textarea class="form-control" id="alamat" name="alamat" maxlength="5000" rows="2"><?= htmlspecialchars($formValues['alamat'] ?? $editReferral['alamat'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea></div>
                                        <div class="form-group"><label for="paket">Paket</label><input class="form-control" id="paket" name="paket" maxlength="100" value="<?= htmlspecialchars($formValues['paket'] ?? $editReferral['paket'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
                                        <div class="form-group">
                                            <label for="komisi">Komisi (Rp)</label>
                                            <div class="input-group currency-input-group">
                                                <div class="input-group-prepend"><span class="input-group-text">Rp</span></div>
                                                <input type="text" class="form-control" id="komisi" name="komisi" inputmode="decimal" data-money-input value="<?= htmlspecialchars($formValues['komisi'] ?? $editReferral['komisi'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                            </div>
                                        </div>
                                        <button type="submit" class="btn btn-primary"><?= $isEditing ? 'Simpan Perubahan' : 'Kirim ke Sales'; ?></button>
                                        <?php if ($isEditing): ?><a href="sales.php" class="btn btn-secondary">Batal</a><?php endif; ?>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="card shadow mb-4">
                        <div class="card-header py-3">
                            <h6 class="m-0 font-weight-bold text-primary">
                                Daftar Pelanggan <span class="badge badge-primary"><?= count($referrals); ?> pelanggan</span>
                            </h6>
                        </div>
                        <div class="card-body">
                            <?php if ($isSalesAccount): ?><p class="text-muted">Komisi setiap pelanggan ditentukan oleh admin.</p><?php endif; ?>
                            <div class="table-responsive">
                                <table class="table table-bordered" width="100%" cellspacing="0">
                                    <thead><tr><th>No.</th><?php if ($isAdmin): ?><th>Sales</th><?php endif; ?><th>Nama</th><th>No. Telepon</th><th>Alamat</th><th>Paket</th><th>Komisi</th><?php if ($canUpdate || $canDelete): ?><th>Aksi</th><?php endif; ?></tr></thead>
                                    <tbody>
                                        <?php if (!$referrals): ?>
                                            <tr><td colspan="<?= ($isAdmin ? 7 : 6) + (($canUpdate || $canDelete) ? 1 : 0); ?>" class="text-center text-muted">Belum ada pelanggan referral.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($referrals as $index => $referral): ?>
                                                <tr>
                                                    <td><?= $index + 1; ?></td>
                                                    <?php if ($isAdmin): ?><td><?= htmlspecialchars($referral['sales_username'], ENT_QUOTES, 'UTF-8'); ?></td><?php endif; ?>
                                                    <td><?= htmlspecialchars($referral['nama'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                    <td><?= htmlspecialchars($referral['notlp'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                                    <td><?= nl2br(htmlspecialchars($referral['alamat'] ?? '', ENT_QUOTES, 'UTF-8')); ?></td>
                                                    <td><?= htmlspecialchars($referral['paket'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                                    <td><?= $referral['komisi'] === null ? '-' : 'Rp ' . number_format((float) $referral['komisi'], 0, ',', '.'); ?></td>
                                                    <?php if ($canUpdate || $canDelete): ?>
                                                        <td class="text-nowrap">
                                                            <?php if ($canUpdate): ?><a class="btn btn-warning btn-sm" href="sales.php?edit=<?= (int) $referral['id']; ?>">Ubah</a><?php endif; ?>
                                                            <?php if ($canDelete): ?>
                                                                <form method="post" class="d-inline" onsubmit="return confirm('Hapus pelanggan referral ini? Komisi terkait juga akan dihapus dari total.');">
                                                                    <input type="hidden" name="action" value="delete">
                                                                    <input type="hidden" name="id" value="<?= (int) $referral['id']; ?>">
                                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                                                </form>
                                                            <?php endif; ?>
                                                        </td>
                                                    <?php endif; ?>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="alert alert-success mb-0 font-weight-bold">
                                Total komisi: Rp <?= number_format($totalCommission, 0, ',', '.'); ?>
                                <span class="font-weight-normal">(jumlah komisi yang diinput admin)</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <footer class="sticky-footer bg-white"><div class="container my-auto"><div class="copyright text-center my-auto"><span>Copyright &copy; Anugerah Signal Abadi 2026</span></div></div></footer>
        </div>
    </div>
    <script src="vendor/jquery/jquery.min.js"></script>
    <script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="vendor/jquery-easing/jquery.easing.min.js"></script>
    <script src="js/sb-admin-2.js"></script>
    <script src="js/form-inputs.js"></script>
</body>
</html>
