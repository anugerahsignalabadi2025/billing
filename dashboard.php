<?php
# untuk menampilkan ringkasan usaha
require_once __DIR__ . '/auth.php';

# mengambil angka harga dari nama paket internet
function dashboard_package_amount($package)
{
    if (!is_string($package) || trim($package) === '') {
        return 0.0;
    }

    preg_match_all('/(?:rp\s*)?(\d[\d.,]*)\s*(rb|ribu|jt|juta)?/iu', $package, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    if (!$matches) {
        return 0.0;
    }

    $suffixAmount = null;
    $rupiahAmount = null;
    foreach ($matches as $match) {
        $suffix = strtolower($match[2][0] ?? '');
        $hasRupiahPrefix = preg_match('/^rp\s*/iu', substr($package, $match[0][1])) === 1;
        if (in_array($suffix, ['rb', 'ribu', 'jt', 'juta'], true)) {
            $suffixAmount = $match;
        } elseif ($hasRupiahPrefix) {
            $rupiahAmount = $match;
        }
    }
    if ($suffixAmount === null && $rupiahAmount === null && preg_match('/^\s*\d[\d.,]*\s*$/u', $package) !== 1) {
        return 0.0;
    }
    $selected = $suffixAmount ?? $rupiahAmount ?? end($matches);

    $amountText = $selected[1][0];
    $suffix = strtolower($selected[2][0] ?? '');
    if ($suffix === '') {
        $amount = (float) str_replace([',', '.'], '', $amountText);
    } else {
        if (str_contains($amountText, '.') && str_contains($amountText, ',')) {
            $amountText = str_replace(',', '.', str_replace('.', '', $amountText));
        } elseif (preg_match('/[.,]\d{3}$/', $amountText) === 1) {
            $amountText = str_replace([',', '.'], '', $amountText);
        } else {
            $amountText = str_replace(',', '.', $amountText);
        }

        $amount = (float) $amountText;
        $amount *= in_array($suffix, ['rb', 'ribu'], true) ? 1000 : 1000000;
    }

    return $amount;
}

$conn = mysqli_connect('localhost', 'root', 'maruto33', 'billing_asa');
if (!$conn) {
    http_response_code(500);
    die('Koneksi database gagal: ' . htmlspecialchars(mysqli_connect_error(), ENT_QUOTES, 'UTF-8'));
}

billing_prepare_payment_records($conn);

$selectedPaymentPeriod = $_GET['periode_pembayaran'] ?? '';
if (!is_string($selectedPaymentPeriod) || ($selectedPaymentPeriod !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $selectedPaymentPeriod))) {
    http_response_code(400);
    die('Periode pembayaran tidak valid.');
}

$paymentPeriodsResult = mysqli_query($conn, 'SELECT DISTINCT DATE_FORMAT(p.tanggal, "%Y-%m") AS periode
    FROM omset_pembayaran p
    INNER JOIN omset o ON o.id = p.omset_id
    WHERE 1=1' . billing_data_scope_sql('o') . '
    ORDER BY periode DESC');
if (!$paymentPeriodsResult) {
    http_response_code(500);
    die('Gagal mengambil daftar periode pembayaran: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
$paymentPeriods = [];
while ($periodRow = mysqli_fetch_assoc($paymentPeriodsResult)) {
    $paymentPeriods[] = $periodRow['periode'];
}
mysqli_free_result($paymentPeriodsResult);

$paymentAnalysisSql = 'SELECT COALESCE(NULLIF(TRIM(p.metode_pembayaran), \'\'), \'Metode belum diisi\') AS metode,
    SUM(p.nominal) AS total, COUNT(*) AS jumlah
    FROM omset_pembayaran p
    INNER JOIN omset o ON o.id = p.omset_id
    WHERE 1=1' . billing_data_scope_sql('o');
if ($selectedPaymentPeriod !== '') {
    $paymentAnalysisSql .= ' AND p.tanggal >= ? AND p.tanggal < ?';
}
$paymentAnalysisSql .= ' GROUP BY COALESCE(NULLIF(TRIM(p.metode_pembayaran), \'\'), \'Metode belum diisi\') ORDER BY total DESC';
$paymentAnalysisStmt = mysqli_prepare($conn, $paymentAnalysisSql);
if (!$paymentAnalysisStmt) {
    http_response_code(500);
    die('Gagal menyiapkan analisis pembayaran: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
if ($selectedPaymentPeriod !== '') {
    $periodStart = $selectedPaymentPeriod . '-01';
    $periodEnd = date('Y-m-d', strtotime('+1 month', strtotime($periodStart)));
    mysqli_stmt_bind_param($paymentAnalysisStmt, 'ss', $periodStart, $periodEnd);
}
if (!mysqli_stmt_execute($paymentAnalysisStmt)) {
    $error = mysqli_stmt_error($paymentAnalysisStmt);
    mysqli_stmt_close($paymentAnalysisStmt);
    http_response_code(500);
    die('Gagal mengambil analisis pembayaran: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
}
$paymentAnalysisResult = mysqli_stmt_get_result($paymentAnalysisStmt);
$paymentAnalysis = [];
$paymentAnalysisTotal = 0.0;
while ($paymentRow = mysqli_fetch_assoc($paymentAnalysisResult)) {
    $paymentRow['total'] = (float) $paymentRow['total'];
    $paymentRow['jumlah'] = (int) $paymentRow['jumlah'];
    $paymentAnalysis[] = $paymentRow;
    $paymentAnalysisTotal += $paymentRow['total'];
}
mysqli_stmt_close($paymentAnalysisStmt);

$queries = [
    'total_pelanggan' => 'SELECT COUNT(*) AS total FROM datapelangganasa WHERE 1=1' . billing_data_scope_sql(),
    'total_tagihan' => 'SELECT COALESCE(SUM(nominal), 0) AS total FROM omset WHERE 1=1' . billing_data_scope_sql(),
    'total_dibayar' => 'SELECT COALESCE(SUM(dibayar), 0) AS total FROM omset WHERE 1=1' . billing_data_scope_sql(),
    'total_pengeluaran_tetap' => 'SELECT COALESCE(SUM(nominal), 0) AS total FROM pengeluaran_tetap WHERE 1=1' . billing_data_scope_sql(),
    'total_pengeluaran_takterduga' => 'SELECT COALESCE(SUM(nominal), 0) AS total FROM pengeluaran_takterduga WHERE 1=1' . billing_data_scope_sql(),
];

$totals = [];
foreach ($queries as $key => $query) {
    $result = mysqli_query($conn, $query);
    if (!$result) {
        http_response_code(500);
        die('Gagal mengambil data dashboard: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
    }
    $row = mysqli_fetch_assoc($result);
    $totals[$key] = (float) $row['total'];
    mysqli_free_result($result);
}

$packagesResult = mysqli_query($conn, 'SELECT paket FROM datapelangganasa WHERE paket IS NOT NULL AND paket <> ""' . billing_data_scope_sql());
if (!$packagesResult) {
    http_response_code(500);
    die('Gagal mengambil harga paket pelanggan: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
$totals['total_omset'] = 0.0;
while ($packageRow = mysqli_fetch_assoc($packagesResult)) {
    $totals['total_omset'] += dashboard_package_amount($packageRow['paket']);
}
mysqli_free_result($packagesResult);

$total_pengeluaran = $totals['total_pengeluaran_tetap'] + $totals['total_pengeluaran_takterduga'];
$total_bersih = $totals['total_dibayar'] - $total_pengeluaran;
$sisa_tagihan = $totals['total_tagihan'] - $totals['total_dibayar'];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>ASA - Dashboard</title>
    <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,300,300i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">
    <link href="css/sb-admin-2.min.css" rel="stylesheet">
    <link href="css/responsive-admin.css" rel="stylesheet">
</head>

<body id="page-top">
    <div id="wrapper">
        <ul class="navbar-nav bg-gradient-primary sidebar sidebar-dark accordion" id="accordionSidebar">
            <a class="sidebar-brand d-flex align-items-center justify-content-center" href="dashboard.php">
                <div class="sidebar-brand-icon rotate-n-15"></div>
                <div class="sidebar-brand-text mx-3">ASA</div>
            </a>
            <hr class="sidebar-divider my-0">
            <li class="nav-item active">
                <a class="nav-link" href="dashboard.php">
                    <i class="fas fa-fw fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="tables.php">
                    <i class="fas fa-fw fa-table"></i>
                    <span>Daftar Pelanggan</span>
                </a>
            </li>
            <hr class="sidebar-divider d-none d-md-block">
            <li class="nav-item">
                <a class="nav-link collapsed" href="#" data-toggle="collapse" data-target="#collapseKeuangan"
                    aria-expanded="false" aria-controls="collapseKeuangan">
                    <i class="fas fa-fw fa-wallet"></i>
                    <span>Keuangan</span>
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
                    <button id="sidebarToggleTop" class="btn btn-link d-lg-none rounded-circle mr-3">
                        <i class="fa fa-bars"></i>
                    </button>
                    <ul class="navbar-nav ml-auto">
                        <li class="nav-item">
                            <span class="nav-link"><?= htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); ?></span>
                        </li>
                    </ul>
                </nav>

                <div class="container-fluid">
                    <div class="d-sm-flex align-items-center justify-content-between mb-4">
                        <h1 class="h3 mb-0 text-gray-800">Dashboard Ringkasan ASA</h1>
                    </div>

                    <div class="row">
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-primary shadow h-100 py-2">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Pelanggan</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format($totals['total_pelanggan'], 0, ',', '.'); ?> Orang</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-success shadow h-100 py-2">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Total Omset</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">Rp <?= number_format($totals['total_omset'], 0, ',', '.'); ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-danger shadow h-100 py-2">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Total Pengeluaran</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">Rp <?= number_format($total_pengeluaran, 0, ',', '.'); ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-warning shadow h-100 py-2">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Sisa Tagihan</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">Rp <?= number_format($sisa_tagihan, 0, ',', '.'); ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-info shadow h-100 py-2">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Omset Bersih</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">Rp <?= number_format($total_bersih, 0, ',', '.'); ?></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-lg-6 mb-4">
                            <div class="card shadow h-100">
                                <div class="card-header py-3">
                                    <h6 class="m-0 font-weight-bold text-primary">Ringkasan Pengeluaran</h6>
                                </div>
                                <div class="card-body">
                                    <p class="mb-2">Pengeluaran Tetap <span class="float-right">Rp <?= number_format($totals['total_pengeluaran_tetap'], 0, ',', '.'); ?></span></p>
                                    <p class="mb-0">Pengeluaran Takterduga <span class="float-right">Rp <?= number_format($totals['total_pengeluaran_takterduga'], 0, ',', '.'); ?></span></p>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-6 mb-4">
                            <div class="card shadow h-100">
                                <div class="card-header py-3">
                                    <h6 class="m-0 font-weight-bold text-primary">Akses Cepat</h6>
                                </div>
                                <div class="card-body">
                                    <a href="tables.php" class="btn btn-primary btn-sm mb-2">Daftar Pelanggan</a>
                                    <a href="omset.php" class="btn btn-success btn-sm mb-2">Data Omset</a>
                                    <a href="pengeluaran_tetap.php" class="btn btn-danger btn-sm mb-2">Pengeluaran Tetap</a>
                                    <a href="pengeluaran_takterduga.php" class="btn btn-warning btn-sm mb-2">Pengeluaran Takterduga</a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow mb-4">
                        <div class="card-header py-3 d-flex flex-column flex-md-row align-items-md-center justify-content-between">
                            <h6 class="m-0 font-weight-bold text-primary">Analisis Pembayaran per Metode</h6>
                            <form method="get" class="form-inline mt-2 mt-md-0">
                                <label for="periode_pembayaran" class="mr-2">Periode:</label>
                                <select name="periode_pembayaran" id="periode_pembayaran" class="form-control form-control-sm mr-2">
                                    <option value="">Semua periode</option>
                                    <?php foreach ($paymentPeriods as $period): ?>
                                        <option value="<?= htmlspecialchars($period, ENT_QUOTES, 'UTF-8'); ?>" <?= $selectedPaymentPeriod === $period ? 'selected' : ''; ?>>
                                            <?= htmlspecialchars(substr($period, 5, 2) . '/' . substr($period, 0, 4), ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm">Tampilkan</button>
                            </form>
                        </div>
                        <div class="card-body">
                            <p class="text-muted">Persentase dihitung dari total pembayaran yang tercatat pada periode terpilih.</p>
                            <?php if (!$paymentAnalysis): ?>
                                <div class="text-muted">Belum ada pembayaran pada periode ini.</div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-bordered mb-0">
                                        <thead>
                                            <tr>
                                                <th>Metode Pembayaran</th>
                                                <th>Total Dibayar</th>
                                                <th>Persentase</th>
                                                <th>Jumlah Transaksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($paymentAnalysis as $payment): ?>
                                                <?php $paymentPercentage = $paymentAnalysisTotal > 0 ? ($payment['total'] / $paymentAnalysisTotal) * 100 : 0; ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($payment['metode'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                    <td>Rp <?= number_format($payment['total'], 0, ',', '.'); ?></td>
                                                    <td><?= number_format($paymentPercentage, 1, ',', '.'); ?>%</td>
                                                    <td><?= number_format($payment['jumlah'], 0, ',', '.'); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                        <tfoot>
                                            <tr class="font-weight-bold">
                                                <td>Total</td>
                                                <td>Rp <?= number_format($paymentAnalysisTotal, 0, ',', '.'); ?></td>
                                                <td><?= $paymentAnalysisTotal > 0 ? '100%' : '0%'; ?></td>
                                                <td><?= number_format(array_sum(array_column($paymentAnalysis, 'jumlah')), 0, ',', '.'); ?></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            <?php endif; ?>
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
</body>

</html>
