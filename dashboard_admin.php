<?php
session_start();
include 'db_connect.php'; // Pastikan file ini ada dan koneksi berhasil

// Pastikan pengguna sudah login
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

// --- Fungsi-fungsi Pengambilan Data Summary ---

function getTotalWarga($conn) {
    $sql = "SELECT COUNT(*) AS total FROM warga";
    $result = $conn->query($sql);
    if ($result) {
        $row = $result->fetch_assoc();
        return $row['total'];
    }
    return 0; // Mengembalikan 0 jika query gagal
}

function getTotalPeserta($conn) {
    $sql = "SELECT COUNT(*) AS total FROM peserta"; // Mengambil dari tabel 'peserta'
    $result = $conn->query($sql);
    if ($result) {
        $row = $result->fetch_assoc();
        return $row['total'];
    }
    return 0; // Mengembalikan 0 jika query gagal
}

function getRekapKeuangan($conn) {
    $total_pemasukan = 0;
    $total_pengeluaran = 0;

    $sql = "SELECT jenis, SUM(jumlah) AS total_jumlah FROM keuangan GROUP BY jenis";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            // Perbaikan: Gunakan 'uang_masuk' dan 'uang_keluar' sesuai ENUM di tabel keuangan
            if ($row['jenis'] == 'uang_masuk') {
                $total_pemasukan = $row['total_jumlah'];
            } elseif ($row['jenis'] == 'uang_keluar') {
                $total_pengeluaran = $row['total_jumlah'];
            }
        }
    }
    $sisa_uang = $total_pemasukan - $total_pengeluaran;

    return [
        'pemasukan' => $total_pemasukan,
        'pengeluaran' => $total_pengeluaran,
        'sisa_uang' => $sisa_uang
    ];
}

function getTotalDagingTerdistribusi($conn) {
    $total_data = 0;
    $total_used = 0;

    $sql_total = "SELECT COUNT(*) AS total_data FROM data";
    $result_total = $conn->query($sql_total);
    if ($result_total) {
        $row_total = $result_total->fetch_assoc();
        $total_data = $row_total['total_data'];
    }

    $sql_used = "SELECT COUNT(*) AS total_used FROM data WHERE is_used = 1";
    $result_used = $conn->query($sql_used);
    if ($result_used) {
        $row_used = $result_used->fetch_assoc();
        $total_used = $row_used['total_used'];
    }

    return ['used' => $total_used, 'total' => $total_data];
}

// --- Panggil Fungsi untuk Mendapatkan Data Summary ---
$totalWarga = getTotalWarga($conn);
$totalPeserta = getTotalPeserta($conn);
$rekapKeuangan = getRekapKeuangan($conn);
$dagingTerdistribusi = getTotalDagingTerdistribusi($conn);

// --- Fungsi untuk Mengambil Data Tabel ---
function fetchWargaData($conn) {
    $data = [];
    $sql = "SELECT NIK, nama, tempat_lahir, tanggal_lahir, jenis_kelamin, alamat, agama, status_perkawinan, pekerjaan, kewarganegaraan FROM warga ORDER BY NIK ASC";
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
    }
    return $data;
}

function fetchRegistrasiData($conn) {
    $data = [];
    // Mengambil data langsung dari tabel 'registrasi' sesuai gambar yang diberikan
    $sql = "SELECT id_peserta, username, password, nik, nama, level FROM registrasi ORDER BY id_peserta ASC";
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
    }
    return $data;
}

function fetchKeuanganData($conn) {
    $data = [];
    // MODIFIKASI: Tambahkan JOIN ke tabel 'registrasi' untuk mendapatkan username
    $sql = "SELECT
                k.*,
                p.level AS level_peserta,
                r.username AS peserta_username
            FROM
                keuangan k
            LEFT JOIN
                peserta p ON k.id_peserta = p.id_peserta
            LEFT JOIN
                registrasi r ON k.id_peserta = r.id_peserta
            ORDER BY k.tanggal DESC, k.id_keuangan DESC";
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
    }
    return $data;
}

function fetchPembagianDagingData($conn) {
    $data = [];
    // PERBAIKAN PENTING DI SINI: Menggabungkan tabel 'data' dan 'peserta' serta 'warga'
    $sql = "SELECT
                d.id_pembagian,
                d.id_peserta AS data_id_peserta, -- Alias untuk id_peserta dari tabel data
                d.nama AS nama_dari_data,        -- Nama dari tabel data (untuk penerima umum)
                d.qrcode_path,
                d.is_used,
                p.nik,                           -- NIK dari tabel peserta
                p.level,                         -- Level dari tabel peserta
                p.jumlah_daging_kg,              -- Jumlah daging dari tabel peserta
                p.status_ambil,                  -- Status ambil dari tabel peserta
                w.nama AS nama_dari_warga        -- Nama dari tabel warga (jika peserta terdaftar sebagai warga)
            FROM
                data d
            LEFT JOIN
                peserta p ON d.id_peserta = p.id_peserta
            LEFT JOIN
                warga w ON p.nik = w.NIK
            ORDER BY
                d.id_pembagian ASC";
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            // Tentukan nama penerima yang akan ditampilkan
            // Prioritaskan nama dari tabel warga jika ada id_peserta dan nama warga
            if (!empty($row['data_id_peserta']) && !empty($row['nama_dari_warga'])) {
                $row['nama_penerima_final'] = $row['nama_dari_warga'];
            } else {
                $row['nama_penerima_final'] = $row['nama_dari_data']; // Gunakan nama dari tabel data jika tidak terhubung ke peserta/warga
            }
            
            // Jumlah daging final akan diambil dari peserta, jika NULL maka tampil '-'
            $row['jumlah_daging_final'] = $row['jumlah_daging_kg'];

            $data[] = $row;
        }
    }
    return $data;
}


// Panggil fungsi untuk mendapatkan data tabel
$wargaData = fetchWargaData($conn);
$registrasiData = fetchRegistrasiData($conn); // Ini akan fetch dari tabel 'peserta'
$keuanganData = fetchKeuanganData($conn);
$pembagianDagingData = fetchPembagianDagingData($conn);

// Tutup koneksi setelah semua data diambil
$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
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
            background-color:rgb(109, 189, 180);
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
            margin-right: 15px;
            font-weight: 600;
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

        /* Layout with Sidebar */
        .wrapper {
            display: flex;
            flex: 1; /* Allow wrapper to grow and take available height */
        }

        .sidebar {
            width: 250px;
            background-color:  #00796b; /* Darker shade for sidebar */
            color: white;
            padding: 20px;
            box-shadow: 2px 0 5px rgba(0, 0, 0, 0.1);
            display: flex;
            flex-direction: column;
            padding-top: 30px;
        }

        .sidebar h2 {
            text-align: center;
            margin-bottom: 30px;
            color: #ecf0f1;
            font-size: 24px;
        }

        .sidebar ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .sidebar ul li {
            margin-bottom: 15px;
        }

        .sidebar ul li a {
            color: white;
            text-decoration: none;
            padding: 10px 15px;
            display: block;
            border-radius: 8px;
            transition: background-color 0.3s ease, color 0.3s ease;
            display: flex;
            align-items: center;
        }

        .sidebar ul li a i {
            margin-right: 10px;
            font-size: 1.2em;
        }

        .sidebar ul li a:hover,
        .sidebar ul li a.active-sidebar-link {
            background-color: #007bff; /* Highlight active/hovered link */
            color: white;
        }

        .main-content {
            flex-grow: 1;
            padding: 30px;
            max-width: calc(100% - 250px); /* Adjust max-width based on sidebar width */
            margin: 20px; /* Adjust margin for overall content */
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        }
        .summary-boxes {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .summary-box {
            background-color: #f9f9f9;
            border-radius: 10px;
            padding: 25px;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            justify-content: space-between;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
            color: white;
            position: relative;
            overflow: hidden;
            min-height: 120px;
        }
        .summary-box .icon {
            position: absolute;
            top: 15px;
            right: 15px;
            font-size: 2.5em;
            opacity: 0.4;
        }
        .summary-box .value {
            font-size: 2.8em;
            font-weight: 700;
            margin-bottom: 5px;
            z-index: 1; /* Pastikan di atas ikon */
        }
        .summary-box .label {
            font-size: 1.1em;
            font-weight: 500;
            text-transform: uppercase;
            z-index: 1;
        }

        /* Warna untuk Summary Boxes */
        .summary-box.warga {
            background: linear-gradient(45deg, #28a745, #218838); /* Hijau */
        }
        .summary-box.peserta {
            background: linear-gradient(45deg, #ffc107, #e0a800); /* Kuning/Oranye */
        }
        /* Style untuk Kotak Rekapitulasi Keuangan */
        .summary-box.keuangan-rekap {
            background: linear-gradient(45deg, #007bff, #0056b3); /* Biru */
            color: white;
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            align-items: flex-start; /* Mengatur ke kiri */
            padding: 25px; /* Sesuaikan padding */
            min-height: 120px;
        }
        .summary-box.keuangan-rekap .icon {
            position: absolute;
            top: 15px;
            right: 15px;
            font-size: 2.5em;
            color: rgba(255, 255, 255, 0.4);
            opacity: 0.8;
        }
        .summary-box.keuangan-rekap .financial-summary-dashboard {
            text-align: left; /* Teks rata kiri */
            margin-top: 5px;
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .financial-summary-dashboard p {
            margin: 2px 0; /* Jarak antar baris teks */
            font-size: 0.9em;
            font-weight: 500;
        }
        .financial-summary-dashboard p strong {
            font-size: 1.2em; /* Ukuran font untuk nilai uang */
            display: inline; /* Agar nominal sejajar dengan label */
        }
        .financial-summary-dashboard .sisa strong {
            font-size: 1.5em; /* Ukuran font lebih besar untuk Sisa */
            color: #ffd700; /* Warna kuning emas untuk sisa */
        }
        .summary-box.keuangan-rekap .label {
            margin-top: 10px;
            font-size: 1.1em;
            font-weight: 500;
            text-transform: uppercase;
            color: rgba(255, 255, 255, 0.9);
        }

        .summary-box.daging {
            background: linear-gradient(45deg, #17a2b8, #138496); /* Biru muda */
        }

        .dashboard-sections {
            margin-top: 30px;
        }
        .nav-tabs {
            display: flex;
            justify-content: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #ddd;
        }
        .nav-tab {
            padding: 12px 20px;
            cursor: pointer;
            border: 1px solid transparent;
            border-bottom: none;
            border-radius: 8px 8px 0 0;
            background-color: #f0f0f0;
            color: #555;
            font-weight: 600;
            transition: all 0.3s ease;
            margin: 0 5px;
            text-align: center;
            min-width: 150px;
        }
        .nav-tab:hover {
            background-color: #e9e9e9;
            color: #333;
        }
        .nav-tab.active {
            background-color: #007bff;
            color: white;
            border-color: #007bff;
            box-shadow: 0 -2px 8px rgba(0, 123, 255, 0.2);
        }
        .tab-content {
            display: none;
            padding: 20px 0;
        }
        .tab-content.active {
            display: block;
        }
        .add-button {
            background-color: #28a745;
            color: white;
            padding: 8px 15px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            font-weight: 600;
            margin-bottom: 15px;
            display: inline-block;
            transition: background-color 0.3s ease;
        }
        .add-button:hover {
            background-color: #218838;
        }
        
        /* Container untuk tabel agar tidak keluar garis */
        .table-container {
            overflow-x: auto; /* Membuat tabel bisa discroll secara horizontal jika lebar konten melebihi lebar container */
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 0; /* Sesuaikan margin-top karena sudah ada div .table-container */
            background-color: white;
            min-width: 800px; /* Lebar minimum untuk tabel agar tidak terlalu sempit */
        }
        th, td {
            padding: 12px 15px;
            border-bottom: 1px solid #e0e0e0;
            text-align: left;
            white-space: nowrap; /* Mencegah teks melipat */
        }
        th {
            background-color: #007bff;
            color: white;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.9em;
        }
        tr:nth-child(even) {
            background-color: #f8f8f8;
        }
        tr:hover {
            background-color: #f1f1f1;
        }
        td .action-buttons a {
            margin-right: 8px;
            text-decoration: none;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.9em;
        }
        td .action-buttons .edit-btn {
            background-color: #ffc107;
            color: #333;
        }
        td .action-buttons .delete-btn {
            background-color: #dc3545;
            color: white;
        }
        td .action-buttons .edit-btn:hover {
            background-color: #e0a800;
        }
        td .action-buttons .delete-btn:hover {
            background-color: #c82333;
        }
        .no-data {
            text-align: center;
            padding: 20px;
            color: #777;
            font-style: italic;
        }
        td img {
            max-width: 80px;
            height: auto;
            border-radius: 4px;
        }

        /* Footer Styles */
        .footer {
            background-color: rgb(109, 189, 180); /* Match sidebar color */
            color: white;
            text-align: center;
            padding: 15px 20px;
            font-size: 0.9em;
            box-shadow: 0 -2px 4px rgba(0, 0, 0, 0.1);
            margin-top: auto; /* Push footer to the bottom */
        }

        /* Responsive adjustments */
        @media (max-width: 992px) {
            .wrapper {
                flex-direction: column;
            }
            .sidebar {
                width: 100%;
                height: auto;
                padding: 15px 0;
                box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            }
            .sidebar ul {
                display: flex;
                flex-wrap: wrap;
                justify-content: center;
            }
            .sidebar ul li {
                margin: 5px 10px;
            }
            .main-content {
                max-width: 100%;
                margin: 20px auto;
            }
            .nav-tabs {
                flex-wrap: wrap;
            }
            .nav-tab {
                min-width: unset;
                flex: 1 1 auto;
                margin: 5px;
            }
        }

        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                padding: 15px 20px;
            }
            .header h1 {
                font-size: 24px;
                margin-bottom: 10px;
            }
            .user-info {
                flex-direction: column;
            }
            .user-info .username {
                margin-right: 0;
                margin-bottom: 5px;
            }
            .summary-boxes {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Dashboard Admin</h1>
        <div class="user-info">
            <span class="username">Halo, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
            <a href="logout.php" class="logout-btn">Logout</a>
        </div>
    </div>

    <div class="wrapper">
        <div class="sidebar">
            <h2>Menu</h2>
            <ul>
                <li><a href="#" data-tab="warga" class="sidebar-link active-sidebar-link"><i class="fas fa-users"></i> Data Warga</a></li>
                <li><a href="#" data-tab="registrasi" class="sidebar-link"><i class="fas fa-user-plus"></i> Data Registrasi</a></li>
                <li><a href="#" data-tab="keuangan" class="sidebar-link"><i class="fas fa-wallet"></i> Data Keuangan</a></li>
                <li><a href="#" data-tab="pembagian_daging" class="sidebar-link"><i class="fas fa-box"></i> Pembagian Daging</a></li>
            </ul>
        </div>

        <div class="main-content">
            <div class="summary-boxes">
                <div class="summary-box warga">
                    <div class="icon"><i class="fas fa-users"></i></div>
                    <div class="value"><?php echo $totalWarga; ?></div>
                    <div class="label">Total Warga</div>
                </div>
                <div class="summary-box peserta">
                    <div class="icon"><i class="fas fa-user-plus"></i></div>
                    <div class="value"><?php echo $totalPeserta; ?></div>
                    <div class="label">Total Peserta</div>
                </div>
                
                <div class="summary-box keuangan-rekap">
                    <div class="icon"><i class="fas fa-wallet"></i></div>
                    <div class="financial-summary-dashboard">
                        <p>Pemasukan: <strong>Rp <?php echo number_format($rekapKeuangan['pemasukan'], 0, ',', '.'); ?></strong></p>
                        <p>Pengeluaran: <strong>Rp <?php echo number_format($rekapKeuangan['pengeluaran'], 0, ',', '.'); ?></strong></p>
                        <p class="sisa">Sisa: <strong>Rp <?php echo number_format($rekapKeuangan['sisa_uang'], 0, ',', '.'); ?></strong></p>
                    </div>
                    <div class="label">Rekapitulasi Keuangan</div>
                </div>

                <div class="summary-box daging">
                    <div class="icon"><i class="fas fa-check-circle"></i></div>
                    <div class="value"><?php echo $dagingTerdistribusi['used'] . '/' . $dagingTerdistribusi['total']; ?></div>
                    <div class="label">Daging Terdistribusi</div>
                </div>
            </div>

            <div class="dashboard-sections">
                <div id="warga" class="tab-content active">
                    <a href="add_warga.php" class="add-button">+ Tambah Data Warga</a>
                    <?php if (!empty($wargaData)): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>NIK</th>
                                        <th>Nama</th>
                                        <th>Tempat Lahir</th>
                                        <th>Tanggal Lahir</th>
                                        <th>Jenis Kelamin</th>
                                        <th>Alamat</th>
                                        <th>Agama</th>
                                        <th>Status Perkawinan</th> 
                                        <th>Pekerjaan</th>
                                        <th>Kewarganegaraan</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($wargaData as $warga): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($warga['NIK']); ?></td>
                                            <td><?php echo htmlspecialchars($warga['nama']); ?></td>
                                            <td><?php echo htmlspecialchars($warga['tempat_lahir']); ?></td>
                                            <td><?php echo htmlspecialchars($warga['tanggal_lahir']); ?></td>
                                            <td><?php echo htmlspecialchars($warga['jenis_kelamin']); ?></td>
                                            <td><?php echo htmlspecialchars($warga['alamat']); ?></td>
                                            <td><?php echo htmlspecialchars($warga['agama']); ?></td>
                                            <td><?php echo htmlspecialchars($warga['status_perkawinan']); ?></td>
                                            <td><?php echo htmlspecialchars($warga['pekerjaan']); ?></td>
                                            <td><?php echo htmlspecialchars($warga['kewarganegaraan']); ?></td> 
                                            <td class="action-buttons">
                                                <a href="edit_warga.php?nik=<?php echo htmlspecialchars($warga['NIK']); ?>" class="edit-btn">Edit</a>
                                                <a href="delete_warga.php?table=warga&id=<?php echo htmlspecialchars($warga['NIK']); ?>" class="delete-btn" onclick="return confirm('Anda yakin ingin menghapus data ini?');">Hapus</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="no-data">Tidak ada data warga.</p>
                    <?php endif; ?>
                </div>

               <div id="registrasi" class="tab-content">

    <a href="add_registrasi.php" class="add-button">+ Tambah Data Registrasi</a>
    <?php if (!empty($registrasiData)): ?>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID Peserta</th>
                        <th>Username</th>
                        <th>Password</th>
                        <th>NIK</th>
                        <th>Nama</th>
                        <th>Level</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($registrasiData as $reg): ?>
                        <tr>
                           <td><?php echo htmlspecialchars($reg['id_peserta'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($reg['username']); ?></td>
                            <td><?php echo htmlspecialchars($reg['password']); ?></td> <td><?php echo htmlspecialchars($reg['nik']); ?></td>
                            <td><?php echo htmlspecialchars($reg['nama']); ?></td>
                            <td><?php echo htmlspecialchars($reg['level']); ?></td>
                            <td class="action-buttons">
                                <a href="edit_registrasi.php?id=<?php echo htmlspecialchars($reg['id_peserta']); ?>" class="edit-btn">Edit</a>
                                <a href="delete_registrasi.php?id=<?php echo htmlspecialchars($reg['id_peserta']); ?>" class="delete-btn" onclick="return confirm('Anda yakin ingin menghapus data ini?');">Hapus</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="no-data">Tidak ada data registrasi.</p>
    <?php endif; ?>
</div>

                <div id="keuangan" class="tab-content">
                    <a href="add_keuangan.php" class="add-button">+ Tambah Data Keuangan</a>
                    <?php if (!empty($keuanganData)): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>ID Keuangan</th>
                                        <th>ID Peserta</th>
                                        <th>Level Peserta</th> <th>Tanggal</th>
                                        <th>Keterangan</th>
                                        <th>Jenis</th>
                                        <th>Jumlah</th>
                                        <th>Kategori</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($keuanganData as $keu): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($keu['id_keuangan']); ?></td>
                                            <td>
                                                <?php 
                                                // MODIFIKASI: Tampilkan ID Peserta dan Username
                                                if (!empty($keu['id_peserta'])) {
                                                    if (!empty($keu['peserta_username'])) {
                                                        echo htmlspecialchars($keu['id_peserta'] . ' - ' . $keu['peserta_username']);
                                                    } else {
                                                        echo htmlspecialchars($keu['id_peserta'] . ' - (Username tidak ditemukan)');
                                                    }
                                                } else {
                                                    echo 'Umum';
                                                }
                                                ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($keu['level_peserta'] ?? 'Umum'); ?></td> <td><?php echo htmlspecialchars($keu['tanggal']); ?></td>
                                            <td><?php echo htmlspecialchars($keu['keterangan']); ?></td>
                                            <td><?php echo htmlspecialchars($keu['jenis']); ?></td>
                                            <td>Rp <?php echo number_format($keu['jumlah'], 0, ',', '.'); ?></td>
                                            <td><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $keu['kategori']))); ?></td>
                                            <td class="action-buttons">
                                                <a href="edit_keuangan.php?id=<?php echo htmlspecialchars($keu['id_keuangan']); ?>" class="edit-btn">Edit</a>
                                                <a href="delete_keuangan.php?id=<?php echo htmlspecialchars($keu['id_keuangan']); ?>" class="delete-btn" onclick="return confirm('Anda yakin ingin menghapus data ini?');">Hapus</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="no-data">Tidak ada data keuangan.</p>
                    <?php endif; ?>
                </div>

                <div id="pembagian_daging" class="tab-content">
                    <a href="add_pembagian.php" class="add-button">+ Tambah Data Pembagian Daging</a> 
                    <?php if (!empty($pembagianDagingData)): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>ID Daging</th>
                                        <th>ID Peserta</th>
                                        <th>NIK</th>
                                        <th>Level</th>
                                        <th>Jumlah Daging (kg)</th>
                                        <th>Status Ambil</th>
                                        <th>Nama Penerima</th>
                                        <th>QR Code</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pembagianDagingData as $daging): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($daging['id_pembagian']); ?></td>
                                            <td><?php echo htmlspecialchars($daging['data_id_peserta'] ?? '-'); ?></td>
                                            <td><?php echo htmlspecialchars($daging['nik'] ?? '-'); ?></td>
                                            <td><?php echo htmlspecialchars($daging['level'] ?? '-'); ?></td>
                                            <td><?php echo htmlspecialchars($daging['jumlah_daging_final'] ?? '-'); ?></td>
                                            <td><?php echo htmlspecialchars($daging['status_ambil'] ?? '-'); ?></td>
                                            <td><?php echo htmlspecialchars($daging['nama_penerima_final'] ?? '-'); ?></td>
                                            <td>
                                                <?php
                                                $qr_path = !empty($daging['qrcode_path']) ? $daging['qrcode_path'] : '';
                                                // Asumsi folder 'qrcodes/' ada di root web
                                                $qr_full_path = 'qrcodes/' . basename($qr_path); // Pastikan hanya nama file setelah path
                                                
                                                if (!empty($qr_path) && file_exists($qr_full_path)):
                                                ?>
                                                    <img src="<?php echo htmlspecialchars($qr_full_path); ?>" alt="QR Code" onerror="this.onerror=null;this.src='path/to/placeholder.png';">
                                                <?php
                                                else:
                                                    echo 'Tidak ada QR';
                                                endif;
                                                ?>
                                            </td>
                                            <td class="action-buttons">
                                                <a href="edit_pembagian.php?id=<?php echo htmlspecialchars($daging['id_pembagian']); ?>" class="edit-btn">Edit</a>
                                                <a href="delete_pembagian.php?id=<?php echo htmlspecialchars($daging['id_pembagian']); ?>" class="delete-btn" onclick="return confirm('Anda yakin ingin menghapus data ini?');">Hapus</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="no-data">Tidak ada data pembagian daging.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="footer">
        <p>&copy; <?php echo date("Y"); ?> Sistem Uas Pwm. All rights reserved.</p>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarLinks = document.querySelectorAll('.sidebar-link');
            const tabContents = document.querySelectorAll('.tab-content');

            function activateTab(tabId) {
                // Deactivate all links and content
                sidebarLinks.forEach(link => link.classList.remove('active-sidebar-link'));
                tabContents.forEach(content => content.classList.remove('active'));

                // Activate selected link and content
                const activeLink = document.querySelector(`.sidebar-link[data-tab="${tabId}"]`);
                const activeContent = document.getElementById(tabId);
                
                if (activeLink) activeLink.classList.add('active-sidebar-link');
                if (activeContent) activeContent.classList.add('active');

                // Simpan tab aktif ke local storage
                localStorage.setItem('activeTab', tabId);
            }

            // Atur tab aktif saat halaman dimuat
            const savedTab = localStorage.getItem('activeTab');
            if (savedTab) {
                activateTab(savedTab);
            } else {
                // Default ke tab 'warga' jika belum ada di local storage
                activateTab('warga');
            }

            // Tambahkan event listener untuk setiap link sidebar
            sidebarLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    e.preventDefault(); // Mencegah perilaku default link
                    const tabId = this.getAttribute('data-tab');
                    activateTab(tabId);
                });
            });
        });
    </script>
</body>
</html>