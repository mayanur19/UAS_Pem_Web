<?php
session_start();

// Periksa apakah pengguna sudah login. Jika tidak, arahkan ke halaman login.
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

include 'db_connect.php'; // Pastikan file ini ada dan berisi koneksi database Anda

$nik_to_edit = null;
$warga_data = [];
$message = '';
$error_message = '';

if (isset($_GET['nik'])) {
    $nik_to_edit = htmlspecialchars($_GET['nik']);

    // Ambil data warga berdasarkan NIK
    $stmt = $conn->prepare("SELECT * FROM warga WHERE nik = ?");
    $stmt->bind_param("s", $nik_to_edit);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $warga_data = $result->fetch_assoc();
    } else {
        $error_message = "Data warga dengan NIK tersebut tidak ditemukan.";
    }
    $stmt->close();
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle form submission for update
    $nik = htmlspecialchars($_POST['nik']);
    $nama = htmlspecialchars($_POST['nama']);
    $tempat_lahir = htmlspecialchars($_POST['tempat_lahir']);
    $tanggal_lahir = htmlspecialchars($_POST['tanggal_lahir']);
    $jenis_kelamin = htmlspecialchars($_POST['jenis_kelamin']);
    $alamat = htmlspecialchars($_POST['alamat']);
    $agama = htmlspecialchars($_POST['agama']);
    $status_perkawinan = htmlspecialchars($_POST['status_perkawinan']);
    $pekerjaan = htmlspecialchars($_POST['pekerjaan']);
    $kewarganegaraan = htmlspecialchars($_POST['kewarganegaraan']);

    // Perbarui data warga
    $stmt = $conn->prepare("UPDATE warga SET nama=?, tempat_lahir=?, tanggal_lahir=?, jenis_kelamin=?, alamat=?, agama=?, status_perkawinan=?, pekerjaan=?, kewarganegaraan=? WHERE nik=?");
    $stmt->bind_param("ssssssssss", $nama, $tempat_lahir, $tanggal_lahir, $jenis_kelamin, $alamat, $agama, $status_perkawinan, $pekerjaan, $kewarganegaraan, $nik);

    if ($stmt->execute()) {
        $message = "Data warga berhasil diperbarui.";
        // Untuk melihat perubahan langsung, Anda bisa mengarahkan kembali ke halaman edit
        // Atau ke halaman dashboard
       // header("Location: dashboard_admin.php");
        // exit();
        // Ambil ulang data setelah update agar form menampilkan data terbaru
        $stmt_select = $conn->prepare("SELECT * FROM warga WHERE nik = ?");
        $stmt_select->bind_param("s", $nik);
        $stmt_select->execute();
        $result_select = $stmt_select->get_result();
        if ($result_select->num_rows > 0) {
            $warga_data = $result_select->fetch_assoc();
        }
        $stmt_select->close();

    } else {
        $error_message = "Error memperbarui data: " . $stmt->error;
    }
    $stmt->close();
} else {
    $error_message = "Tidak ada NIK yang disediakan untuk diedit.";
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Data Warga</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f0f2f5;
            margin: 0;
            padding: 20px;
            color: #333;
        }
        .container {
            max-width: 800px; /* Lebar kontainer yang lebih kecil untuk form */
            margin: 20px auto;
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            padding: 30px;
        }
        h1 {
            color: #00796b;
            font-size: 28px;
            margin-bottom: 30px;
            text-align: center;
            border-bottom: 2px solid #00796b;
            padding-bottom: 10px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #555;
        }
        input[type="text"],
        input[type="date"],
        select {
            width: calc(100% - 20px); /* Kurangi padding untuk lebar penuh */
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 16px;
            box-sizing: border-box; /* Penting untuk padding */
        }
        input[type="submit"] {
            background-color: #00796b;
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            font-size: 18px;
            cursor: pointer;
            transition: background-color 0.3s ease;
            font-weight: 600;
            margin-top: 20px;
            display: block; /* Agar tombol berada di baris baru */
            width: 100%; /* Lebar penuh */
        }
        input[type="submit"]:hover {
            background-color: #005f56;
        }
        .back-link {
            display: block;
            text-align: center;
            margin-top: 20px;
            color: #007bff;
            text-decoration: none;
            font-weight: 600;
        }
        .back-link:hover {
            text-decoration: underline;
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
    <div class="container">
        <h1>Edit Data Warga</h1>

        <?php if ($message): ?>
            <div class="message"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="error-message"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <?php if (!empty($warga_data)): ?>
            <form method="POST" action="edit_warga.php">
                <input type="hidden" name="nik" value="<?php echo htmlspecialchars($warga_data['nik']); ?>">

                <div class="form-group">
                    <label for="nama">Nama:</label>
                    <input type="text" id="nama" name="nama" value="<?php echo htmlspecialchars($warga_data['nama']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="tempat_lahir">Tempat Lahir:</label>
                    <input type="text" id="tempat_lahir" name="tempat_lahir" value="<?php echo htmlspecialchars($warga_data['tempat_lahir']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="tanggal_lahir">Tanggal Lahir:</label>
                    <input type="date" id="tanggal_lahir" name="tanggal_lahir" value="<?php echo htmlspecialchars($warga_data['tanggal_lahir']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="jenis_kelamin">Jenis Kelamin:</label>
                    <select id="jenis_kelamin" name="jenis_kelamin" required>
                        <option value="Laki-laki" <?php echo ($warga_data['jenis_kelamin'] == 'Laki-laki') ? 'selected' : ''; ?>>Laki-laki</option>
                        <option value="Perempuan" <?php echo ($warga_data['jenis_kelamin'] == 'Perempuan') ? 'selected' : ''; ?>>Perempuan</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="alamat">Alamat:</label>
                    <input type="text" id="alamat" name="alamat" value="<?php echo htmlspecialchars($warga_data['alamat']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="agama">Agama:</label>
                    <select id="agama" name="agama" required>
                        <option value="Islam" <?php echo ($warga_data['agama'] == 'Islam') ? 'selected' : ''; ?>>Islam</option>
                        <option value="Kristen" <?php echo ($warga_data['agama'] == 'Kristen') ? 'selected' : ''; ?>>Kristen</option>
                        <option value="Katolik" <?php echo ($warga_data['agama'] == 'Katolik') ? 'selected' : ''; ?>>Katolik</option>
                        <option value="Hindu" <?php echo ($warga_data['agama'] == 'Hindu') ? 'selected' : ''; ?>>Hindu</option>
                        <option value="Buddha" <?php echo ($warga_data['agama'] == 'Buddha') ? 'selected' : ''; ?>>Buddha</option>
                        <option value="Konghucu" <?php echo ($warga_data['agama'] == 'Konghucu') ? 'selected' : ''; ?>>Konghucu</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="status_perkawinan">Status Perkawinan:</label>
                    <select id="status_perkawinan" name="status_perkawinan" required>
                        <option value="Belum Kawin" <?php echo ($warga_data['status_perkawinan'] == 'Belum Kawin') ? 'selected' : ''; ?>>Belum Kawin</option>
                        <option value="Kawin" <?php echo ($warga_data['status_perkawinan'] == 'Kawin') ? 'selected' : ''; ?>>Kawin</option>
                        <option value="Cerai Hidup" <?php echo ($warga_data['status_perkawinan'] == 'Cerai Hidup') ? 'selected' : ''; ?>>Cerai Hidup</option>
                        <option value="Cerai Mati" <?php echo ($warga_data['status_perkawinan'] == 'Cerai Mati') ? 'selected' : ''; ?>>Cerai Mati</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="pekerjaan">Pekerjaan:</label>
                    <input type="text" id="pekerjaan" name="pekerjaan" value="<?php echo htmlspecialchars($warga_data['pekerjaan']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="kewarganegaraan">Kewarganegaraan:</label>
                    <input type="text" id="kewarganegaraan" name="kewarganegaraan" value="<?php echo htmlspecialchars($warga_data['kewarganegaraan']); ?>" required>
                </div>

                <input type="submit" value="Simpan Perubahan">
            </form>
        <?php endif; ?>

        <a href="dashboard_admin.php" class="back-link">Kembali ke Dashboard</a>
    </div>
</body>
</html>