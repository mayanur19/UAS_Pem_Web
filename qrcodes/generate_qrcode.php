<?php
session_start(); // Pastikan session_start() ada di paling atas jika Anda menggunakan session
require 'phpqrcode/qrlib.php'; // Pastikan path ini benar relative terhadap file ini
include 'db_connect.php'; // Pastikan path ini benar relative terhadap file ini

// Periksa apakah pengguna sudah login dan levelnya admin (opsional, sangat disarankan untuk halaman ini)
// Jika halaman ini hanya bisa diakses admin, uncomment dan sesuaikan logic di bawah
/*
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION['level'] !== 'admin') {
    // Redirect ke halaman login atau tampilkan pesan error
    header("Location: login.php");
    exit();
}
*/

$message = ''; // Variabel untuk menyimpan pesan status
$generated_qr_path = ''; // Variabel untuk menyimpan path QR code yang dihasilkan/ditemukan
$data_item = null; // Variabel untuk menyimpan data pembagian daging

// Pastikan ID pembagian diberikan melalui parameter GET
if (isset($_GET['id'])) {
    $id_pembagian = $_GET['id'];

    // Validasi input ID untuk mencegah SQL Injection (walaupun prepared statement sudah cukup aman)
    if (!filter_var($id_pembagian, FILTER_VALIDATE_INT)) {
        $message = "ID Pembagian tidak valid.";
    } else {
        // Ambil data item dari tabel 'data' (pembagian daging)
        // Kita juga perlu mengambil 'nama' dari tabel 'data' atau 'warga' jika 'nama' ada di 'warga'
        // Jika 'nama' di tabel 'data' adalah nama penerima, gunakan itu.
        // Jika 'nama' ada di tabel 'warga' dan 'data' hanya menyimpan 'id_peserta' (NIK),
        // maka Anda perlu JOIN tabel 'warga' untuk mendapatkan nama peserta.
        
        // Contoh JOIN jika 'nama' ada di tabel 'warga' dan 'data' punya 'id_peserta' (NIK):
        // (Berdasarkan skema database Anda: `data` memiliki `id_peserta` dan `nama`. `warga` memiliki `nik` dan `nama`.)
        // Jika `nama` di tabel `data` memang nama penerima daging, maka langsung gunakan `data.nama`.
        // Jika `nama` di `data` itu adalah nama item, dan nama penerima ada di `warga` melalui `id_peserta`,
        // maka join seperti ini:
        $stmt = $conn->prepare("SELECT d.id_pembagian, d.id_peserta, w.nama as nama_peserta 
                                FROM data d 
                                LEFT JOIN warga w ON d.id_peserta = w.nik 
                                WHERE d.id_pembagian = ?");
        $stmt->bind_param('i', $id_pembagian);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            $data_item = $row; // Simpan data yang ditemukan
            
            // Cek apakah sudah ada QR code untuk item ini
            $check_qr_stmt = $conn->prepare("SELECT qrcode_path FROM data WHERE id_pembagian = ?");
            $check_qr_stmt->bind_param('i', $id_pembagian);
            $check_qr_stmt->execute();
            $qr_result = $check_qr_stmt->get_result();
            $existing_qr = $qr_result->fetch_assoc();

            if (empty($existing_qr['qrcode_path']) || !file_exists($existing_qr['qrcode_path'])) {
                // Jika belum ada QR code atau pathnya kosong/file tidak ditemukan, generate yang baru
                $token = uniqid('qr_', true); // Generate token unik
                
                // URL yang akan di-encode dalam QR code
                // PASTIKAN domain ini sesuai dengan domain aplikasi Anda
                $url = "http://uas_pem_web.test/verify_qr.php?token=" . $token;

                // Pastikan folder qrcodes ada dan dapat ditulis
                $qr_dir = 'qrcodes/'; // Folder tempat QR code akan disimpan
                if (!is_dir($qr_dir)) {
                    // Coba buat direktori jika belum ada
                    if (!mkdir($qr_dir, 0755, true)) {
                        $message = "Error: Gagal membuat direktori 'qrcodes/'. Periksa izin folder.";
                        $data_item = null; // Reset data_item agar tidak mencoba generate QR
                    }
                }
                
                if ($data_item) { // Lanjutkan hanya jika direktori berhasil dibuat atau sudah ada
                    $file_name = $token . ".png"; // Nama file QR code
                    $file_path = $qr_dir . $file_name; // Path lengkap file QR code

                    try {
                        // Generate QR code
                        QRcode::png($url, $file_path, QR_ECLEVEL_L, 4); // L = Low error correction, 4 = pixel size
                        $generated_qr_path = $file_path; // Simpan path QR code yang baru dibuat

                        // Update qrcode_path di database
                        $update_stmt = $conn->prepare("UPDATE data SET qrcode_path = ? WHERE id_pembagian = ?");
                        $update_stmt->bind_param('si', $file_path, $id_pembagian);
                        if ($update_stmt->execute()) {
                            $message = "QR Code berhasil dibuat dan disimpan!";
                        } else {
                            $message = "Error menyimpan path QR Code ke database: " . $conn->error; // Gunakan $conn->error
                        }
                        $update_stmt->close();
                    } catch (Exception $e) {
                        $message = "Error saat membuat QR Code: " . $e->getMessage();
                    }
                }
            } else {
                // Jika sudah ada QR code dan file-nya ada, tampilkan yang sudah ada
                $generated_qr_path = $existing_qr['qrcode_path'];
                $message = "QR Code sudah ada untuk item ini.";
            }
            $check_qr_stmt->close();
        } else {
            $message = "Data pembagian daging tidak ditemukan untuk ID: " . htmlspecialchars($id_pembagian);
        }
        $stmt->close();
    }
} else {
    $message = "ID Pembagian tidak disediakan. Gunakan URL seperti: generate_qrcode.php?id=1";
}

$conn->close(); // Tutup koneksi database
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generate QR Code</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f0f2f5;
            margin: 0;
            padding: 20px;
            color: #333;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }
        .container {
            max-width: 500px;
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            padding: 30px;
            text-align: center;
        }
        h2 {
            color: #00796b;
            margin-bottom: 20px;
            border-bottom: 2px solid #00796b;
            padding-bottom: 10px;
            display: inline-block;
        }
        .message {
            padding: 10px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-weight: 600;
        }
        .message.success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .message.error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .qr-image {
            max-width: 100%;
            height: auto;
            border: 1px solid #eee;
            border-radius: 8px;
            padding: 10px;
            margin-top: 20px;
        }
        .info-text {
            margin-top: 15px;
            font-size: 16px; /* Disesuaikan agar lebih jelas */
            color: #666;
            margin-bottom: 5px;
        }
        .back-link {
            display: inline-block;
            margin-top: 25px;
            color: #007bff;
            text-decoration: none;
            font-weight: 600;
        }
        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Generate QR Code</h2>

        <?php if (!empty($message)): ?>
            <div class="message <?php echo strpos($message, 'berhasil') !== false || strpos($message, 'sudah ada') !== false ? 'success' : 'error'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <?php if ($data_item): ?>
            <p class="info-text">Untuk ID Pembagian: <strong><?php echo htmlspecialchars($data_item['id_pembagian']); ?></strong></p>
            <p class="info-text">ID Peserta: <strong><?php echo htmlspecialchars($data_item['id_peserta']); ?></strong></p>
            <p class="info-text">Nama Peserta: <strong><?php echo htmlspecialchars($data_item['nama_peserta'] ?: 'Tidak Ditemukan'); ?></strong></p>
        <?php endif; ?>

        <?php if (!empty($generated_qr_path) && file_exists($generated_qr_path)): ?>
            <img src="<?php echo htmlspecialchars($generated_qr_path); ?>" alt="QR Code" class="qr-image">
            <p class="info-text">QR Code telah dibuat/ditemukan dan siap untuk verifikasi.</p>
        <?php elseif (!empty($generated_qr_path) && !file_exists($generated_qr_path)): ?>
            <p class="message error">Gambar QR Code tidak ditemukan di server. Mungkin ada masalah dengan izin atau path.</p>
        <?php endif; ?>

        <a href="dashboard_admin.php" class="back-link">Kembali ke Dashboard</a>
    </div>
</body>
</html>