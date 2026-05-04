<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

$message = '';
$registrasi_list = [];
$res_reg = $conn->query("SELECT id_peserta, username FROM registrasi ORDER BY username ASC");
if ($res_reg) {
    while ($row = $res_reg->fetch_assoc()) {
        $registrasi_list[] = $row;
    }
}

// Definisi kategori yang diizinkan sesuai ENUM di database
$allowed_categories = ['iuran_qurban', 'admin_qurban', 'pembelian_hewan', 'perlengkapan'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_peserta = $_POST['id_peserta'] ?? null;
    // Jika id_peserta kosong (Tidak Terkait Peserta), set jadi NULL di database
    if (empty($id_peserta)) {
        $id_peserta = NULL;
    }

    $tanggal = $_POST['tanggal'] ?? '';
    $keterangan = $_POST['keterangan'] ?? '';
    $jenis = $_POST['jenis'] ?? ''; // Pemasukan / Pengeluaran
    $jumlah = $_POST['jumlah'] ?? '';
    $kategori = $_POST['kategori'] ?? '';

    if (empty($tanggal) || empty($keterangan) || empty($jenis) || empty($jumlah) || empty($kategori)) {
        $message = "Semua field wajib harus diisi!";
    } elseif (!is_numeric($jumlah) || $jumlah < 0) {
        $message = "Jumlah harus angka positif!";
    } elseif (!in_array($kategori, $allowed_categories)) { // Validasi kategori
        $message = "Kategori yang dipilih tidak valid.";
    } else {
        // Gunakan 'd' untuk tipe data double/decimal jika 'jumlah' bisa berupa float, 's' untuk string
        // Perhatikan 'id_peserta' sekarang bisa NULL, jadi sesuaikan binding string
        $stmt = $conn->prepare("INSERT INTO keuangan (id_peserta, tanggal, keterangan, jenis, jumlah, kategori) VALUES (?, ?, ?, ?, ?, ?)");
        // 'i' for integer (id_peserta), 's' for string (tanggal, keterangan, jenis, kategori), 'd' for double (jumlah)
        // Gunakan "isssds" jika id_peserta selalu int, tapi jika bisa NULL, perlu penanganan khusus atau biarkan sebagai string
        // Untuk id_peserta yang bisa NULL, bisa menggunakan 'i' dan nilai NULL, tapi lebih aman sebagai string dan PHP akan menanganinya
        $stmt->bind_param("isssds", $id_peserta, $tanggal, $keterangan, $jenis, $jumlah, $kategori);


        if ($stmt->execute()) {
            $message = "Data keuangan berhasil ditambahkan!";
        } else {
            $message = "Error: " . $stmt->error;
        }
        $stmt->close();
    }
}

// --- START: Perhitungan Rekapitulasi Keuangan ---
$total_pemasukan_rekap = 0;
$total_pengeluaran_rekap = 0;

$sql_rekap = "SELECT jenis, SUM(jumlah) AS total_jumlah FROM keuangan GROUP BY jenis";
$result_rekap = $conn->query($sql_rekap);

if ($result_rekap && $result_rekap->num_rows > 0) {
    while ($row_rekap = $result_rekap->fetch_assoc()) {
        if ($row_rekap['jenis'] == 'Pemasukan') {
            $total_pemasukan_rekap = $row_rekap['total_jumlah'];
        } elseif ($row_rekap['jenis'] == 'Pengeluaran') {
            $total_pengeluaran_rekap = $row_rekap['total_jumlah'];
        }
    }
}

$sisa_uang = $total_pemasukan_rekap - $total_pengeluaran_rekap;
// --- END: Perhitungan Rekapitulasi Keuangan ---

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Data Keuangan</title>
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
            max-width: 600px;
            margin: 50px auto;
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            padding: 30px;
        }
        h2 {
            color: #00796b;
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #00796b;
            padding-bottom: 10px;
        }
        .message {
            padding: 10px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-weight: 600;
            text-align: center;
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
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #555;
        }
        .form-group input[type="text"],
        .form-group input[type="date"],
        .form-group input[type="number"],
        .form-group select,
        .form-group textarea {
            width: calc(100% - 22px);
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 8px;
            font-size: 16px;
            box-sizing: border-box;
        }
        .form-group input[type="submit"] {
            background-color: #007bff;
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
            transition: background-color 0.3s ease;
            font-weight: 600;
            width: 100%;
        }
        .form-group input[type="submit"]:hover {
            background-color: #0056b3;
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

        /* Styles for financial summary */
        .financial-summary {
            background-color: #e0f2f1;
            border: 1px solid #b2dfdb;
            border-radius: 8px;
            padding: 20px;
            margin-top: 30px;
            margin-bottom: 20px; /* Tambahkan margin bawah */
            text-align: center;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }
        .financial-summary h3 {
            color: #00796b;
            margin-top: 0;
            margin-bottom: 15px;
            font-size: 20px;
            border-bottom: 1px dashed #004d40;
            padding-bottom: 10px;
        }
        .financial-summary p {
            font-size: 18px;
            margin: 10px 0;
            font-weight: 500;
        }
        .financial-summary p strong {
            font-weight: 700;
            color: #004d40;
        }
        .financial-summary .pemasukan strong {
            color: #28a745; /* Green for income */
        }
        .financial-summary .pengeluaran strong {
            color: #dc3545; /* Red for expenses */
        }
        .financial-summary .sisa-uang strong {
            color: #007bff; /* Blue for remaining balance */
            font-size: 22px; /* Larger font for remaining balance */
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Tambah Data Keuangan</h2>

        <?php if (!empty($message)): ?>
            <div class="message <?php echo strpos($message, 'berhasil') !== false ? 'success' : 'error'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <form action="add_keuangan.php" method="POST">
            <div class="form-group">
                <label for="id_peserta">ID Peserta (Opsional):</label>
                <select id="id_peserta" name="id_peserta">
                    <option value="">Tidak Terkait Peserta</option>
                    <?php foreach ($registrasi_list as $reg): ?>
                        <option value="<?php echo htmlspecialchars($reg['id_peserta']); ?>">
                            <?php echo htmlspecialchars($reg['id_peserta'] . ' - ' . $reg['username']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="tanggal">Tanggal:</label>
                <input type="date" id="tanggal" name="tanggal" required value="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="form-group">
                <label for="keterangan">Keterangan:</label>
                <textarea id="keterangan" name="keterangan" rows="3" required></textarea>
            </div>
            <div class="form-group">
                <label for="jenis">Jenis:</label>
                <select id="jenis" name="jenis" required>
                    <option value="">Pilih Jenis</option>
                    <option value="uang_masuk">Pemasukan</option>
                    <option value="uang_keluar">Pengeluaran</option>
                </select>
            </div>
            <div class="form-group">
                <label for="jumlah">Jumlah (Rp):</label>
                <input type="number" id="jumlah" name="jumlah" min="0" step="1" required>
            </div>
            <div class="form-group">
                <label for="kategori">Kategori:</label>
                <select id="kategori" name="kategori" required>
                    <option value="">Pilih Kategori</option>
                    <?php foreach ($allowed_categories as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat); ?>">
                            <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $cat))); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <input type="submit" value="Tambah Data Keuangan">
            </div>
        </form>

        <a href="dashboard_admin.php" class="back-link">Kembali ke Dashboard</a>
    </div>
</body>
</html>