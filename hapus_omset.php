<?php
# untuk menghapus data omset
require_once __DIR__ . '/auth.php';

$conn = mysqli_connect("localhost", "root", "maruto33", "billing_asa");

$id = $_GET["id"];

$invoice = mysqli_query($conn, 'SELECT customer_id FROM omset WHERE id = ' . (int) $id . billing_data_scope_sql());
$invoiceData = mysqli_fetch_assoc($invoice);

if ($invoiceData && $invoiceData['customer_id'] !== null) {
    echo "
        <script>
            alert('Tagihan bulanan otomatis tidak dapat dihapus agar tidak dibuat ulang. Silakan ubah status atau nominal pembayarannya.');
            document.location.href = 'omset.php';
        </script>
    ";
    exit;
}

$query = 'DELETE FROM omset WHERE id = ' . (int) $id . billing_data_scope_sql();
mysqli_query($conn, $query);

if (mysqli_affected_rows($conn) > 0) {
    echo "
        <script>
            alert('Data omset berhasil dihapus!');
            document.location.href = 'omset.php';
        </script>
    ";
} else {
    echo "
        <script>
            alert('Data omset gagal dihapus!');
            document.location.href = 'omset.php';
        </script>
    ";
}
?>
