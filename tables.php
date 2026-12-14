<?php
# untuk menampilkan daftar pelanggan
require_once __DIR__ . '/auth.php';

$conn = mysqli_connect("localhost", "root", "maruto33", "billing_asa"); 

$result = mysqli_query($conn, 'SELECT c.*,
        COALESCE(r.total_tagihan, 0) AS total_tagihan,
        COALESCE(r.total_dibayar, 0) AS total_dibayar,
        COALESCE(r.jumlah_tagihan, 0) AS jumlah_tagihan
    FROM datapelangganasa c
    LEFT JOIN (
        SELECT o.customer_id, SUM(o.nominal) AS total_tagihan, SUM(o.dibayar) AS total_dibayar, COUNT(*) AS jumlah_tagihan
        FROM omset o
        WHERE o.customer_id IS NOT NULL' . billing_data_scope_sql('o') . '
        GROUP BY o.customer_id
    ) r ON r.customer_id = c.id
    WHERE 1=1' . billing_data_scope_sql('c') . '
    ORDER BY c.id ASC');
if (!$result) {
    http_response_code(500);
    die('Gagal mengambil daftar pelanggan: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}

# menghitung lama berlangganan dari tanggal pemasangan
function tables_customer_duration($installationDate)
{
    if (!is_string($installationDate) || $installationDate === '') {
        return 'Belum ada data';
    }

    $installedAt = DateTimeImmutable::createFromFormat('!Y-m-d', $installationDate);
    if (!$installedAt || $installedAt->format('Y-m-d') !== $installationDate) {
        return 'Belum ada data';
    }

    $today = new DateTimeImmutable('today');
    if ($installedAt > $today) {
        return 'Tanggal pemasangan belum tiba';
    }

    $duration = $installedAt->diff($today);
    if ($duration->y === 0 && $duration->m === 0) {
        return $duration->d . ' hari';
    }

    $parts = [];
    if ($duration->y > 0) {
        $parts[] = $duration->y . ' tahun';
    }
    if ($duration->m > 0) {
        $parts[] = $duration->m . ' bulan';
    }

    return implode(' ', $parts);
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

    <title>ASA - Daftar Pelanggan</title>

    <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,300,300i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">

    <link href="css/sb-admin-2.min.css" rel="stylesheet">
    <link href="css/responsive-admin.css" rel="stylesheet">
    <link href="vendor/datatables/dataTables.bootstrap4.min.css" rel="stylesheet">

</head>

<body id="page-top">

    <div id="wrapper">

        <ul class="navbar-nav bg-gradient-primary sidebar sidebar-dark accordion" id="accordionSidebar">

            <a class="sidebar-brand d-flex align-items-center justify-content-center" href="index.php">
                <div class="sidebar-brand-icon rotate-n-15">
                </div>
                <div class="sidebar-brand-text mx-3">ASA <sup></sup></div>
            </a>

            <hr class="sidebar-divider my-0">

            <li class="nav-item">
                <a class="nav-link" href="index.php">
                    <i class="fas fa-fw fa-tachometer-alt"></i>
                    <span>Dashboard</span></a>
            </li>

            <li class="nav-item active">
                <a class="nav-link" href="tables.php">
                    <i class="fas fa-fw fa-table"></i>
                    <span>Daftar Pelanggan</span></a>
            </li>

            <hr class="sidebar-divider d-none d-md-block">
  
            <li class="nav-item">
                <a class="nav-link collapsed" href="#" data-toggle="collapse" data-target="#collapseKeuangan"
                    aria-expanded="true" aria-controls="collapseKeuangan">
                    <i class="fas fa-fw fa-wallet"></i>
                    <span>Keuangan</span>
                </a>
                
                <div id="collapseKeuangan" class="collapse" aria-labelledby="headingTwo" data-parent="#accordionSidebar">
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
                    <form class="form-inline">
                        <button id="sidebarToggleTop" class="btn btn-link d-lg-none rounded-circle mr-3">
                            <i class="fa fa-bars"></i>
                        </button>
                    </form>

                    <ul class="navbar-nav ml-auto">
                        <li class="nav-item dropdown no-arrow">
                            <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button"
                                data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <span class="mr-2 d-none d-lg-inline text-gray-600 small"><?= htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); ?></span>
                                <img class="img-profile rounded-circle" src="img/undraw_profile.svg">
                            </a>
                            <div class="dropdown-menu dropdown-menu-right shadow animated--grow-in"
                                aria-labelledby="userDropdown">
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item" href="#" data-toggle="modal" data-target="#logoutModal">
                                    <i class="fas fa-sign-out-alt fa-sm fa-fw mr-2 text-gray-400"></i>
                                    Logout
                                </a>
                            </div>
                        </li>
                    </ul>
                </nav>

                <div class="container-fluid">

                    <?php if (isset($_GET['copied'])): ?>
                        <div class="alert alert-success" role="alert">Data berhasil disalin sebagai data baru milik admin utama.</div>
                    <?php endif; ?>
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold text-primary">Tabel Daftar Pelanggan</h6>
                            <div>
                                <a href="export_pelanggan.php?type=excel" class="btn btn-success btn-sm mr-1">
                                    <i class="fas fa-file-excel"></i> Export Excel
                                </a>
                                <a href="export_pelanggan.php?type=json" target="_blank" class="btn btn-info btn-sm mr-1">
                                    <i class="fas fa-code"></i> API / JSON
                                </a>
                                <?php if (billing_can('create')): ?><a href="tambah.php" class="btn btn-primary btn-sm">
                                    <i class="fas fa-plus"></i> Tambah Pelanggan
                                </a><?php endif; ?>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-bordered" id="dataTable" data-sequential-number="true" width="100%" cellspacing="0">
                                    <thead>
                                        <tr>
                                            <th>No.</th>
                                            <th>Nama</th>
                                            <th>Nomor Telepon</th>
                                            <th>Alamat</th>
                                            <th>Paket</th>
                                            <th>Tanggal Pemasangan</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($row = mysqli_fetch_assoc($result)): ?>
                                        <tr>
                                            <td data-order="<?= (int) $row['id']; ?>">0</td>
                                            <td>
                                                <?php
                                                $profile = [
                                                    'nama' => $row['nama'] ?? '',
                                                    'notlp' => $row['notlp'] ?? '',
                                                    'alamat' => $row['alamat'] ?? '',
                                                    'paket' => $row['paket'] ?? '',
                                                    'tanggal_pemasangan' => $row['tanggal_pemasangan'] ?? '',
                                                    'lama_berlangganan' => tables_customer_duration($row['tanggal_pemasangan'] ?? null),
                                                    'total_tagihan' => (float) ($row['total_tagihan'] ?? 0),
                                                    'total_dibayar' => (float) ($row['total_dibayar'] ?? 0),
                                                    'jumlah_tagihan' => (int) ($row['jumlah_tagihan'] ?? 0),
                                                ];
                                                ?>
                                                <button type="button" class="btn btn-link p-0 text-left customer-profile-trigger"
                                                    data-customer="<?= htmlspecialchars(json_encode($profile, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-toggle="modal" data-target="#customerProfileModal">
                                                    <?= htmlspecialchars($row["nama"] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                                </button>
                                            </td>
                                            <td><?= htmlspecialchars((string) ($row["notlp"] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars($row["alamat"] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars($row["paket"] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars($row["tanggal_pemasangan"] ?? "-", ENT_QUOTES, "UTF-8"); ?></td>
                                            <td>
                                                <?php if (!empty($_SESSION['is_superadmin']) && $row['owner_admin_id'] !== null): ?>
                                                <form method="post" action="copy_user_data.php" class="d-inline" onsubmit="return confirm('Salin baris ini ke data admin utama? Jika diulang, salinan baru akan dibuat.');">
                                                    <input type="hidden" name="entity" value="customer">
                                                    <input type="hidden" name="id" value="<?= (int) $row['id']; ?>">
                                                    <input type="hidden" name="source_owner_id" value="<?= (int) $row['owner_admin_id']; ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                                    <button type="submit" class="btn btn-info btn-sm"><i class="fas fa-copy"></i> Ambil</button>
                                                </form>
                                                <?php endif; ?>
                                                <?php if (billing_can('update')): ?><a href="ubah.php?id=<?= $row["id"]; ?>" class="btn btn-warning btn-sm">
                                                    <i class="fas fa-edit"></i> Edit
                                                </a><?php endif; ?>
                                                <?php if (billing_can('delete')): ?><a href="hapus.php?id=<?= $row["id"]; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin ingin menghapus data ini?');">
                                                    <i class="fas fa-trash"></i> Hapus
                                                </a><?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endwhile; ?> 
                                    </tbody>
                                </table>
                            </div>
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

    <a class="scroll-to-top rounded" href="#page-top">
        <i class="fas fa-angle-up"></i>
    </a>

    <div class="modal fade" id="logoutModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel"
        aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalLabel">Ready to Leave?</h5>
                    <button class="close" type="button" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">×</span>
                    </button>
                </div>
                <div class="modal-body">Select "Logout" below if you are ready to end your current session.</div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" type="button" data-dismiss="modal">Cancel</button>
                    <a class="btn btn-primary" href="logout.php">Logout</a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="customerProfileModal" tabindex="-1" role="dialog" aria-labelledby="customerProfileName" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-gradient-primary text-white">
                    <div>
                        <div class="small text-white-50">PROFIL PELANGGAN</div>
                        <h5 class="modal-title font-weight-bold" id="customerProfileName"></h5>
                    </div>
                    <button class="close text-white" type="button" data-dismiss="modal" aria-label="Tutup">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body p-4">
                    <div class="row text-center mb-4">
                        <div class="col-6 border-right">
                            <div class="small text-muted">Total Tagihan Terhubung</div>
                            <div class="h5 font-weight-bold text-primary mb-0" id="customerProfileRevenue"></div>
                        </div>
                        <div class="col-6">
                            <div class="small text-muted">Total Dibayar</div>
                            <div class="h5 font-weight-bold text-success mb-0" id="customerProfilePaid"></div>
                        </div>
                    </div>
                    <div class="bg-light rounded p-3 mb-3">
                        <div class="small text-muted">Lama Berlangganan</div>
                        <div class="font-weight-bold" id="customerProfileDuration"></div>
                        <div class="small text-muted mt-2">Tanggal Pemasangan</div>
                        <div id="customerProfileInstallDate"></div>
                    </div>
                    <div class="row">
                        <div class="col-sm-6 mb-3">
                            <div class="small text-muted">Nomor Telepon</div>
                            <div id="customerProfilePhone"></div>
                        </div>
                        <div class="col-sm-6 mb-3">
                            <div class="small text-muted">Paket</div>
                            <div id="customerProfilePackage"></div>
                        </div>
                        <div class="col-12">
                            <div class="small text-muted">Alamat</div>
                            <div id="customerProfileAddress" class="text-break"></div>
                        </div>
                    </div>
                    <div class="small text-muted mt-3" id="customerProfileInvoiceCount"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script src="vendor/jquery/jquery.min.js"></script>
    <script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="vendor/jquery-easing/jquery.easing.min.js"></script>
    <script src="js/sb-admin-2.js"></script>
    <script src="vendor/datatables/jquery.dataTables.min.js"></script>
    <script src="vendor/datatables/dataTables.bootstrap4.min.js"></script>
    <script src="js/demo/datatables-demo.js?v=3"></script>
    <script>
        $('.customer-profile-trigger').on('click', function () {
            var customer = JSON.parse(this.getAttribute('data-customer'));
            var formatCurrency = function (amount) {
                return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(amount);
            };
            var setProfileValue = function (selector, value, fallback) {
                $(selector).text(value || fallback);
            };

            setProfileValue('#customerProfileName', customer.nama, 'Nama pelanggan');
            setProfileValue('#customerProfilePhone', customer.notlp, 'Belum ada data');
            setProfileValue('#customerProfilePackage', customer.paket, 'Belum ada data');
            setProfileValue('#customerProfileAddress', customer.alamat, 'Belum ada data');
            setProfileValue('#customerProfileDuration', customer.lama_berlangganan, 'Belum ada data');
            setProfileValue('#customerProfileInstallDate', customer.tanggal_pemasangan, 'Belum ada data');
            $('#customerProfileRevenue').text(formatCurrency(customer.total_tagihan));
            $('#customerProfilePaid').text(formatCurrency(customer.total_dibayar));
            $('#customerProfileInvoiceCount').text(customer.jumlah_tagihan + ' tagihan terhubung');
        });
    </script>

</body>

</html>
