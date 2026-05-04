<?php
session_start();

// Periksa apakah pengguna sudah login. Jika tidak, arahkan ke halaman login.
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

include 'db_connect.php'; // Pastikan file ini ada dan berisi koneksi database Anda

$id_keuangan_untuk_edit = null;
$data_keuangan = [];
$pesan = '';
$pesan_error = '';

if (isset($_GET['id'])) {
    $id_keuangan_untuk_edit = htmlspecialchars($_GET['id']);

    // Ambil data keuangan berdasarkan id_keuangan
    $stmt = $conn->prepare("SELECT * FROM keuangan WHERE id_keuangan = ?");
    $stmt->bind_param("i", $id_keuangan_untuk_edit);
    $stmt->execute();
    $hasil = $stmt->get_result();
    if ($hasil->num_rows > 0) {
        $data_keuangan = $hasil->fetch_assoc();
    } else {
        $pesan_error = "Data keuangan dengan ID tersebut tidak ditemukan.";
    }
    $stmt->close();
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Tangani pengiriman formulir untuk pembaruan
    $id_keuangan = htmlspecialchars($_POST['id_keuangan']);
    $tanggal = htmlspecialchars($_POST['tanggal']);
    $jumlah = htmlspecialchars($_POST['jumlah']);
    $jenis_form = htmlspecialchars($_POST['jenis']); // Tangkap nilai dari form terlebih dahulu
    $keterangan = htmlspecialchars($_POST['keterangan']);

    // Konversi nilai 'jenis' dari form agar sesuai dengan ENUM database
    $jenis_db = '';
    if ($jenis_form == 'pemasukan') {
        $jenis_db = 'uang_masuk';
    } elseif ($jenis_form == 'pengeluaran') {
        $jenis_db = 'uang_keluar';
    } else {
        // Tangani kasus jika ada nilai 'jenis' yang tidak diharapkan dari form
        $pesan_error = "Nilai jenis tidak valid.";
        // Anda bisa memilih untuk keluar atau mengatur default
        exit();
    }

    // Perbarui data keuangan menggunakan $jenis_db
    $stmt = $conn->prepare("UPDATE keuangan SET tanggal=?, jumlah=?, jenis=?, keterangan=? WHERE id_keuangan=?");
    $stmt->bind_param("sdssi", $tanggal, $jumlah, $jenis_db, $keterangan, $id_keuangan); // Gunakan $jenis_db di sini

    if ($stmt->execute()) {
        $pesan = "Data keuangan berhasil diperbarui.";
        // Ambil ulang data setelah update agar form menampilkan data terbaru
        $stmt_select = $conn->prepare("SELECT * FROM keuangan WHERE id_keuangan = ?");
        $stmt_select->bind_param("i", $id_keuangan);
        $stmt_select->execute();
        $hasil_select = $stmt_select->get_result();
        if ($hasil_select->num_rows > 0) {
            $data_keuangan = $hasil_select->fetch_assoc();
        }
        $stmt_select->close();

    } else {
        $pesan_error = "Error memperbarui data: " . $stmt->error;
    }
    $stmt->close();
} else {
    $pesan_error = "Tidak ada ID Keuangan yang disediakan untuk diedit.";
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Data Keuangan</title>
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
        input[type="date"],
        input[type="number"], /* Menggunakan type="number" untuk jumlah */
        input[type="text"],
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
        <h1>Edit Data Keuangan</h1>

        <?php if ($pesan): ?>
            <div class="message"><?php echo $pesan; ?></div>
        <?php endif; ?>
        <?php if ($pesan_error): ?>
            <div class="error-message"><?php echo $pesan_error; ?></div>
        <?php endif; ?>

        <?php if (!empty($data_keuangan)): ?>
            <form method="POST" action="edit_keuangan.php">
                <input type="hidden" name="id_keuangan" value="<?php echo htmlspecialchars($data_keuangan['id_keuangan']); ?>">

                <div class="form-group">
                    <label for="tanggal">Tanggal:</label>
                    <input type="date" id="tanggal" name="tanggal" value="<?php echo htmlspecialchars($data_keuangan['tanggal']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="jumlah">Jumlah:</label>
                    <input type="number" id="jumlah" name="jumlah" step="0.01" value="<?php echo htmlspecialchars($data_keuangan['jumlah']); ?>" required>
                    </div>

                <div class="form-group">
                    <label for="jenis">Jenis:</label>
                    <select id="jenis" name="jenis" required>
                        <option value="pemasukan" <?php echo ($data_keuangan['jenis'] == 'pemasukan') ? 'selected' : ''; ?>>Pemasukan</option>
                        <option value="pengeluaran" <?php echo ($data_keuangan['jenis'] == 'pengeluaran') ? 'selected' : ''; ?>>Pengeluaran</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="keterangan">Keterangan:</label>
                    <input type="text" id="keterangan" name="keterangan" value="<?php echo htmlspecialchars($data_keuangan['keterangan']); ?>" required>
                </div>

                <input type="submit" value="Simpan Perubahan">
            </form>
        <?php endif; ?>

        <a href="dashboard_admin.php" class="back-link">Kembali ke Dashboard</a>
    </div>
</body>
</html>