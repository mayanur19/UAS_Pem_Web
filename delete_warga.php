<?php
session_start();

// Periksa apakah pengguna sudah login. Jika tidak, arahkan ke halaman login.
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

include 'db_connect.php'; // Pastikan file ini ada dan berisi koneksi database Anda

// Inisialisasi variabel untuk pesan
$message = '';
$error_message = '';

// Variabel untuk menyimpan parameter yang akan dihapus
$tableName = '';
$idToDelete = '';
$idColumn = '';
$dbTableName = ''; // Nama tabel sebenarnya di database

// Proses jika ada parameter 'table' dan 'id' di URL
if (isset($_GET['table']) && isset($_GET['id'])) {
    $tableName = htmlspecialchars($_GET['table']); // Nama tabel yang dikirim dari link (misal: 'warga', 'registrasi', 'pembagian')
    $idToDelete = htmlspecialchars($_GET['id']);

    $allowedTables = [
        'warga' => 'nik',
        'registrasi' => 'id_peserta',
        'keuangan' => 'id_keuangan',
        'pembagian' => 'id_pembagian' // 'pembagian' adalah alias untuk tabel 'data'
    ];

    // Memastikan nama tabel valid dan mendapatkan nama kolom ID serta nama tabel di DB
    if (array_key_exists($tableName, $allowedTables)) {
        $idColumn = $allowedTables[$tableName];
        $dbTableName = ($tableName == 'pembagian') ? 'data' : $tableName; // Jika 'pembagian', gunakan 'data'
    } else {
        $error_message = "Tabel tidak valid.";
    }

    // Jika konfirmasi sudah diberikan
    if (isset($_GET['confirm']) && $_GET['confirm'] === 'yes' && empty($error_message)) {
        // Persiapkan statement SQL untuk menghapus
        $stmt = $conn->prepare("DELETE FROM " . $dbTableName . " WHERE " . $idColumn . " = ?");

        // Sesuaikan tipe binding parameter berdasarkan kolom ID (s untuk string, i untuk integer)
        // Perhatian: qrcode_path sebenarnya tidak digunakan sebagai ID utama untuk penghapusan, NIK/id_peserta/dll. yang digunakan.
        // Jika qrcode_path benar-benar ID utama di tabel 'data', pastikan tipe data sesuai di database.
        $paramType = ($idColumn == 'nik' || $idColumn == 'qrcode_path') ? 's' : 'i';
        $stmt->bind_param($paramType, $idToDelete);

        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Data berhasil dihapus dari tabel " . htmlspecialchars($tableName) . ".";
            header("Location: dashboard_admin.php"); // Redirect kembali ke dashboard setelah berhasil dihapus
            exit();
        } else {
            $_SESSION['error_message'] = "Error menghapus data: " . $stmt->error;
            header("Location: dashboard_admin.php"); // Redirect kembali ke dashboard jika ada error
            exit();
        }
        $stmt->close();
    } elseif (empty($error_message)) {
        // Tampilan konfirmasi jika belum ada konfirmasi 'yes'
        // HTML untuk halaman konfirmasi akan ditampilkan di bawah
    }
} else {
    $error_message = "Parameter tidak lengkap untuk menghapus data.";
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Konfirmasi Hapus Data</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f0f2f5;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            color: #333;
        }
        .confirm-box {
            background-color: white;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            text-align: center;
            max-width: 500px;
            width: 90%;
        }
        .confirm-box h2 {
            color: #dc3545;
            margin-bottom: 20px;
            font-size: 28px;
        }
        .confirm-box p {
            margin-bottom: 30px;
            font-size: 18px;
            line-height: 1.5;
        }
        .confirm-box .actions {
            display: flex;
            justify-content: center;
            gap: 20px;
            flex-wrap: wrap; /* Agar tombol responsif */
        }
        .confirm-box .actions a {
            background-color: #00796b;
            color: white;
            padding: 12px 25px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            transition: background-color 0.3s ease;
            min-width: 120px; /* Lebar minimum untuk tombol */
            box-sizing: border-box;
        }
        .confirm-box .actions a:hover {
            background-color: #005f56;
        }
        .confirm-box .actions .btn-delete-confirm {
            background-color: #dc3545;
        }
        .confirm-box .actions .btn-delete-confirm:hover {
            background-color: #c82333;
        }
        .message {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 20px;
            text-align: center;
        }
        .error-message {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 20px;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="confirm-box">
        <?php if ($error_message): ?>
            <div class="error-message"><?php echo $error_message; ?></div>
            <div class='actions'>
                <a href='dashboard_admin.php'>Kembali ke Dashboard</a>
            </div>
        <?php elseif (!empty($tableName) && !empty($idToDelete)): // Tampilkan konfirmasi hanya jika parameter valid dan belum dihapus ?>
            <h2>Konfirmasi Penghapusan</h2>
            <p>Apakah Anda yakin ingin menghapus data ini dari tabel <strong>"<?php echo htmlspecialchars($tableName); ?>"</strong> (ID/NIK: <strong>"<?php echo htmlspecialchars($idToDelete); ?>"</strong>)?</p>
            <div class='actions'>
                <a href='dashboard_admin.php'>Batal</a>
                <a href='delete_warga.php?table=<?php echo htmlspecialchars($tableName); ?>&id=<?php echo htmlspecialchars($idToDelete); ?>&confirm=yes' class='btn-delete-confirm'>Ya, Hapus</a>
            </div>
        <?php else: ?>
            <div class="error-message">Aksi penghapusan tidak valid atau parameter tidak lengkap.</div>
            <div class='actions'>
                <a href='dashboard_admin.php'>Kembali ke Dashboard</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>