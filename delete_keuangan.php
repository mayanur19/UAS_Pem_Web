<?php
session_start();

// Periksa apakah pengguna sudah login. Jika tidak, arahkan ke halaman login.
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

include 'db_connect.php'; // Pastikan file ini ada dan berisi koneksi database Anda

// Variabel untuk menyimpan parameter yang akan dihapus
$id_keuangan_untuk_hapus = null;
$info_keuangan_untuk_hapus = ''; // Untuk menampilkan informasi di konfirmasi
$pesan_error = '';

// Proses jika ada parameter 'id' di URL
if (isset($_GET['id'])) {
    $id_keuangan_untuk_hapus = htmlspecialchars($_GET['id']);

    // Ambil informasi keuangan (misal: tanggal, jumlah, jenis) untuk ditampilkan di konfirmasi
    $stmt_ambil = $conn->prepare("SELECT tanggal, jumlah, jenis, keterangan FROM keuangan WHERE id_keuangan = ?");
    $stmt_ambil->bind_param("i", $id_keuangan_untuk_hapus);
    $stmt_ambil->execute();
    $hasil_ambil = $stmt_ambil->get_result();
    if ($hasil_ambil->num_rows > 0) {
        $baris_ambil = $hasil_ambil->fetch_assoc();
        $info_keuangan_untuk_hapus = "Tanggal: " . htmlspecialchars($baris_ambil['tanggal']) .
                                      ", Jumlah: " . htmlspecialchars($baris_ambil['jumlah']) .
                                      ", Jenis: " . htmlspecialchars($baris_ambil['jenis']) .
                                      ", Keterangan: " . htmlspecialchars($baris_ambil['keterangan']);
    } else {
        $pesan_error = "Data keuangan dengan ID tersebut tidak ditemukan.";
    }
    $stmt_ambil->close();

    // Jika konfirmasi sudah diberikan
    if (isset($_GET['confirm']) && $_GET['confirm'] === 'yes' && empty($pesan_error)) {
        // Persiapkan statement SQL untuk menghapus
        $stmt_hapus = $conn->prepare("DELETE FROM keuangan WHERE id_keuangan = ?");
        $stmt_hapus->bind_param("i", $id_keuangan_untuk_hapus);

        if ($stmt_hapus->execute()) {
            $_SESSION['success_message'] = "Data keuangan (ID: " . htmlspecialchars($id_keuangan_untuk_hapus) . ") berhasil dihapus.";
            header("Location: dashboard_admin.php"); // Redirect kembali ke dashboard setelah berhasil dihapus
            exit();
        } else {
            $_SESSION['error_message'] = "Error menghapus data keuangan: " . $stmt_hapus->error;
            header("Location: dashboard_admin.php"); // Redirect kembali ke dashboard jika ada error
            exit();
        }
        $stmt_hapus->close();
    }
    // Jika belum dikonfirmasi atau ada error, HTML konfirmasi akan ditampilkan
} else {
    $pesan_error = "Parameter ID Keuangan tidak lengkap untuk menghapus data.";
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Konfirmasi Hapus Data Keuangan</title>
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
        <?php if ($pesan_error): ?>
            <div class="error-message"><?php echo $pesan_error; ?></div>
            <div class='actions'>
                <a href='dashboard_admin.php'>Kembali ke Dashboard</a>
            </div>
        <?php elseif (!empty($id_keuangan_untuk_hapus)): // Tampilkan konfirmasi hanya jika ID valid dan belum dihapus ?>
            <h2>Konfirmasi Penghapusan Data Keuangan</h2>
            <p>Apakah Anda yakin ingin menghapus data keuangan ini?</p>
            <p><strong>Detail:</strong> <?php echo htmlspecialchars($info_keuangan_untuk_hapus); ?></p>
            <div class='actions'>
                <a href='dashboard_admin.php'>Batal</a>
                <a href='delete_keuangan.php?id=<?php echo htmlspecialchars($id_keuangan_untuk_hapus); ?>&confirm=yes' class='btn-delete-confirm'>Ya, Hapus</a>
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