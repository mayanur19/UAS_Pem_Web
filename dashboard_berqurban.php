<?php
session_start();
include 'db_connect.php'; // Pastikan file ini ada dan koneksi berhasil

// Periksa apakah pengguna sudah login dan levelnya 'warga'
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION['level'] !== 'berqurban') {
    header("Location: login.php");
    exit();
}

// Inisialisasi variabel dari sesi
$nama_warga = $_SESSION['nama'] ?? 'Pengguna';
$level_warga_display = $_SESSION['level'] ?? 'berqurban';
$nik_warga = $_SESSION['nik'] ?? ''; // PENTING: Pastikan ini ada di sini!

$alokasi_daging_ditemukan = false;
$jumlah_daging_warga = 'Belum ditentukan';
$status_ambil_daging = 'Belum diambil';
$qrcode_path_warga = '';

// Hanya jalankan query jika NIK tersedia di sesi
if (!empty($nik_warga)) {
    // Query untuk mengambil data alokasi daging kurban berdasarkan NIK
    $stmt = $conn->prepare("SELECT
                                p.jumlah_daging_kg,
                                p.status_ambil,
                                d.qrcode_path,
                                d.is_used,
                                p.id_peserta,
                                p.level,
                                p.nik,
                                w.nama AS nama_warga_from_warga_table
                            FROM
                                peserta p
                            LEFT JOIN
                                data d ON p.id_peserta = d.id_peserta
                            LEFT JOIN
                                warga w ON p.nik = w.NIK
                            WHERE
                                p.nik = ? AND p.level = 'berqurban'");
    $stmt->bind_param("s", $nik_warga);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $data_warga = $result->fetch_assoc();
        $alokasi_daging_ditemukan = true;
        $jumlah_daging_warga = number_format($data_warga['jumlah_daging_kg'], 2) . ' kg';
        $status_ambil_daging = $data_warga['status_ambil'] == 'sudah' ? 'Sudah Diambil' : 'Belum Diambil';
        $qrcode_path_warga = $data_warga['qrcode_path'];
    }
    $stmt->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Warga</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f0f2f5;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        .header {
            background-color: rgb(109, 189, 180);
            color: white;
            padding: 20px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        .header h1 {
            margin: 0;
            font-size: 28px;
        }
        .user-info {
            font-size: 16px;
            display: flex;
            align-items: center;
        }
        .user-info .username {
            margin-right: 5px;
            font-weight: 600;
        }
        .user-info .level {
            margin-right: 15px;
            font-size: 0.9em;
            opacity: 0.9;
        }
        .logout-btn {
            background-color: #e74c3c;
            color: white;
            padding: 8px 15px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            font-weight: 600;
            transition: background-color 0.3s ease;
        }
        .logout-btn:hover {
            background-color: #c0392b;
        }

        .main-content {
            flex-grow: 1;
            padding: 30px;
            display: flex;
            justify-content: center;
            align-items: flex-start;
        }

        .dashboard-card {
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            padding: 30px;
            width: 100%;
            max-width: 600px;
            text-align: center;
        }

        .dashboard-card h2 {
            color: #333;
            margin-bottom: 25px;
            font-size: 24px;
        }

        .dashboard-card p {
            color: #555;
            font-size: 16px;
            line-height: 1.6;
            margin-bottom: 15px;
        }

        .info-box {
            background-color: #e0f2f1;
            border: 1px solid #00796b;
            border-radius: 8px;
            padding: 20px;
            margin-top: 25px;
        }

        .info-box p {
            margin: 10px 0;
            font-size: 1.1em;
            color: #333;
        }

        .info-box strong {
            color: #00796b;
            font-weight: 700;
        }

        .error-message {
            color: #dc3545;
            margin-top: 20px;
            font-weight: 600;
            font-size: 1.1em;
        }

        .qr-code-section {
            margin-top: 30px;
        }

        .qr-code-section img {
            max-width: 200px;
            height: auto;
            border: 1px solid #ddd;
            padding: 5px;
            border-radius: 5px;
            margin-top: 15px;
        }

        .qr-code-section p {
            font-style: italic;
            color: #777;
            font-size: 0.9em;
        }

        .download-button {
            display: inline-block;
            background-color: #28a745;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            font-weight: 600;
            transition: background-color 0.3s ease;
            margin-top: 20px;
        }

        .download-button:hover {
            background-color: #218838;
        }
        
        .download-qr-button {
            display: inline-block;
            background-color: #007bff;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            font-weight: 600;
            transition: background-color 0.3s ease;
            margin-top: 15px;
            margin-left: 10px;
        }

        .download-qr-button:hover {
            background-color: #0056b3;
        }

        .footer {
            background-color: rgb(109, 189, 180);
            color: white;
            text-align: center;
            padding: 15px 20px;
            font-size: 0.9em;
            box-shadow: 0 -2px 4px rgba(0, 0, 0, 0.1);
            margin-top: auto;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Dashboard Berqurban</h1>
        <div class="user-info">
            <span class="username">Halo, <?php echo htmlspecialchars($nama_warga); ?>!</span>
            <span class="level">(<?php echo htmlspecialchars($level_warga_display); ?>)</span>
            <a href="logout.php" class="logout-btn">Logout</a>
        </div>
    </div>

    <div class="main-content">
        <div class="dashboard-card">
            <h2>Akses Daging Qurban</h2>
            <p>Berikut informasi alokasi daging qurban Anda:</p>

            <?php if ($alokasi_daging_ditemukan): ?>
                <div class="info-box">
                    <p>Nama: <strong><?php echo htmlspecialchars($nama_warga); ?></strong></p>
                    <p>Level: <strong><?php echo htmlspecialchars($level_warga_display); ?></strong></p>
                    <p>NIK Anda: <strong><?php echo htmlspecialchars($nik_warga); ?></strong></p>
                    <p>Jumlah Daging: <strong><?php echo htmlspecialchars($jumlah_daging_warga); ?></strong></p>
                    <p>Status Pengambilan: <strong><?php echo htmlspecialchars($status_ambil_daging); ?></strong></p>
                </div>

                <div class="qr-code-section">
                    <h3>QR Code Pengambilan Daging</h3>
                    <?php
                    $qr_full_path = '';
                    if (!empty($qrcode_path_warga)) {
                        // Asumsi folder 'qrcodes/' ada di root web
                        $qr_full_path = 'qrcodes/' . basename($qrcode_path_warga);
                    }

                    if (!empty($qr_full_path) && file_exists($qr_full_path)):
                    ?>
                        <img src="<?php echo htmlspecialchars($qr_full_path); ?>" alt="QR Code Pengambilan Daging">
                        <p>Tunjukkan QR Code ini kepada panitia saat pengambilan daging.</p>
                        <a href="<?php echo htmlspecialchars($qr_full_path); ?>" download="qr_code_daging_<?php echo htmlspecialchars($nik_warga); ?>.png" class="download-qr-button">Download QR Code (Gambar)</a>
                    <?php else: ?>
                        <p class="error-message">QR Code belum tersedia atau tidak ditemukan. Silakan hubungi panitia.</p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <p class="error-message">NIK tidak ditemukan dalam sesi. Mohon login kembali.</p>
                <p>Tidak ada data alokasi daging kurban yang ditemukan untuk Anda.</p>
                <a href="login.php" class="logout-btn" style="background-color: #00796b; margin-top: 20px;">Login Kembali</a>
            <?php endif; ?>

        </div>
    </div>

    <div class="footer">
        <p>&copy; <?php echo date("Y"); ?> UrbanBeta. All rights reserved.</p>
    </div>
</body>
</html>