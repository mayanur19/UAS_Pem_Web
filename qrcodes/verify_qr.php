<?php
// Pastikan tidak ada session_start() di sini jika tidak diperlukan untuk verifikasi publik.
// Jika verifikasi QR hanya bisa dilakukan oleh admin setelah login, tambahkan session_start() dan cek login.

include 'db_connect.php'; // Sesuaikan path jika berbeda

$token = $_GET['token'] ?? ''; // Ambil token dari URL

if (!$token) {
    die("Token tidak ditemukan."); // Hentikan eksekusi jika token kosong
}

// Cari data di tabel 'data' berdasarkan qr_token dan pastikan belum digunakan
$stmt = $conn->prepare("SELECT id_pembagian, id_peserta, qrcode_path, is_used FROM data WHERE qrcode_path LIKE ? AND is_used = 0");
// Kita mencari qrcode_path yang mengandung token karena qrcode_path disimpan sebagai 'qrcodes/qr_TOKEN.png'
$search_token = "%" . $token . ".png"; // Sesuaikan format penyimpanan jika berbeda
$stmt->bind_param('s', $search_token);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    // Data ditemukan dan belum digunakan
    echo "<h1>Verifikasi QR Code Berhasil!</h1>";
    echo "<p>ID Pembagian: " . htmlspecialchars($row['id_pembagian']) . "</p>";
    echo "<p>ID Peserta: " . htmlspecialchars($row['id_peserta']) . "</p>";
    echo "<p>Status: <strong style='color: green;'>Valid dan Belum Digunakan</strong></p>";

    // Tandai data sebagai sudah digunakan
    $update_stmt = $conn->prepare("UPDATE data SET is_used = 1 WHERE id_pembagian = ?");
    $update_stmt->bind_param('i', $row['id_pembagian']);
    if ($update_stmt->execute()) {
        echo "<p style='color: green; font-weight: bold;'>Data berhasil ditandai sebagai sudah digunakan.</p>";
    } else {
        echo "<p style='color: red;'>Gagal memperbarui status penggunaan: " . $conn->error . "</p>";
    }
    $update_stmt->close();

} else {
    // Data tidak ditemukan atau sudah digunakan
    // Coba cari lagi tanpa is_used = 0 untuk memberikan pesan yang lebih spesifik
    $stmt_check_used = $conn->prepare("SELECT is_used FROM data WHERE qrcode_path LIKE ?");
    $stmt_check_used->bind_param('s', $search_token);
    $stmt_check_used->execute();
    $result_check_used = $stmt_check_used->get_result();

    if ($used_row = $result_check_used->fetch_assoc()) {
        if ($used_row['is_used'] == 1) {
            echo "<h1 style='color: orange;'>QR Code Sudah Pernah Dipakai.</h1>";
            echo "<p>QR Code ini sudah diverifikasi sebelumnya.</p>";
        } else {
            // Ini seharusnya tidak terjadi jika logika pertama benar, tapi sebagai fallback
            echo "<h1 style='color: red;'>QR Code Tidak Valid.</h1>";
            echo "<p>QR Code tidak ditemukan atau tidak sesuai.</p>";
        }
    } else {
        echo "<h1 style='color: red;'>QR Code Tidak Valid.</h1>";
        echo "<p>QR Code tidak ditemukan dalam sistem.</p>";
    }
    $stmt_check_used->close();
}

$stmt->close();
$conn->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi QR Code</title>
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
            text-align: center;
        }
        .container {
            max-width: 600px;
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            padding: 30px;
        }
        h1 {
            color: #00796b;
            margin-bottom: 20px;
            border-bottom: 2px solid #00796b;
            padding-bottom: 10px;
            display: inline-block;
        }
        p {
            font-size: 18px;
            margin-bottom: 10px;
        }
        p strong {
            color: #00796b;
        }
        .back-link {
            display: inline-block;
            margin-top: 30px;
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
        <a href="javascript:history.back()" class="back-link">Kembali</a>
    </div>
</body>
</html>