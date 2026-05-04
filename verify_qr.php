<?php
session_start();
include 'db_connect.php'; // Pastikan file ini ada dan koneksinya benar, misal: $conn = new mysqli(...)

// Uncomment baris ini jika hanya admin yang boleh memverifikasi
/*
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}
*/

$message = '';
$scan_result_status = null; // Menggunakan nama variabel yang lebih deskriptif
$data_pembagian_info = null;
$nama_penerima_display = ''; // Inisialisasi variabel untuk nama penerima

// --- Fungsi untuk memperbarui status pengambilan ---
function markAsTaken($conn, $id_pembagian, $id_peserta) {
    $conn->begin_transaction(); // Mulai transaksi

    try {
        // Update tabel 'data'
        $stmt_data = $conn->prepare("UPDATE data SET is_used = 1 WHERE id_pembagian = ?");
        if (!$stmt_data) {
            throw new Exception("Prepare statement (data) failed: " . $conn->error);
        }
        $stmt_data->bind_param("i", $id_pembagian);
        $stmt_data->execute();
        
        // Periksa apakah ada baris yang terpengaruh
        if ($stmt_data->affected_rows === 0 && $stmt_data->errno == 0) {
            // Jika 0 affected rows dan tidak ada error, mungkin is_used sudah 1
            // Ini bisa diterima, tapi kita bisa tambahkan pesan khusus jika perlu.
            // Untuk saat ini, kita biarkan saja dan lanjutkan.
        } elseif ($stmt_data->affected_rows === 0 && $stmt_data->errno != 0) {
             throw new Exception("Gagal memperbarui status di tabel data.");
        }
        $stmt_data->close();

        // Update tabel 'peserta' jika id_peserta valid
        // Tambahkan kondisi untuk memastikan id_peserta tidak null atau kosong
        if ($id_peserta !== null && $id_peserta !== '') {
            $stmt_peserta = $conn->prepare("UPDATE peserta SET status_ambil = 'sudah' WHERE id_peserta = ?");
            if (!$stmt_peserta) {
                throw new Exception("Prepare statement (peserta) failed: " . $conn->error);
            }
            $stmt_peserta->bind_param("i", $id_peserta);
            $stmt_peserta->execute();

            if ($stmt_peserta->affected_rows === 0 && $stmt_peserta->errno == 0) {
                // Sama seperti di atas, jika 0 affected rows dan tidak ada error, bisa jadi status_ambil sudah 'sudah'
            } elseif ($stmt_peserta->affected_rows === 0 && $stmt_peserta->errno != 0) {
                throw new Exception("Gagal memperbarui status di tabel peserta.");
            }
            $stmt_peserta->close();
        }

        $conn->commit(); // Commit transaksi jika semua berhasil
        return true;
    } catch (Exception $e) {
        $conn->rollback(); // Rollback jika ada kesalahan
        error_log("Error marking as taken: " . $e->getMessage()); // Log error untuk debugging
        return false;
    }
}

// --- Logika Pemrosesan Form ---
$qr_code_value_input_display = ''; // Variabel untuk menyimpan nilai input QR setelah pemrosesan

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Cek apakah ini permintaan verifikasi QR atau permintaan "Tandai Sudah Diambil"
    if (isset($_POST['qr_code_value'])) { // Permintaan verifikasi QR
        $qr_code_value_input = trim($_POST['qr_code_value']);
        $qr_code_value_input_display = $qr_code_value_input; // Simpan untuk ditampilkan kembali

        if (empty($qr_code_value_input)) {
            $message = "Nilai QR Code tidak boleh kosong.";
            $scan_result_status = 'empty_input';
        } else {
            // Regex untuk mengekstrak ID_Pembagian
            if (preg_match('/^ID_Pembagian:(\d+)$/', $qr_code_value_input, $matches)) {
                $id_pembagian_scanned = intval($matches[1]);

                // Query data pembagian
                $stmt = $conn->prepare("SELECT
                                            d.id_pembagian,
                                            d.id_peserta,
                                            d.nama AS nama_pembagian,
                                            d.is_used,
                                            p.level,
                                            p.jumlah_daging_kg,
                                            w.nama AS nama_warga,
                                            p.status_ambil -- Ambil juga status_ambil dari tabel peserta
                                        FROM
                                            data d
                                        LEFT JOIN
                                            peserta p ON d.id_peserta = p.id_peserta
                                        LEFT JOIN
                                            warga w ON p.nik = w.nik
                                        WHERE
                                            d.id_pembagian = ?");
                if (!$stmt) {
                    error_log("Prepare statement failed: (" . $conn->errno . ") " . $conn->error);
                    $message = "Terjadi kesalahan sistem saat menyiapkan query.";
                    $scan_result_status = 'error';
                } else {
                    $stmt->bind_param("i", $id_pembagian_scanned);
                    $stmt->execute();
                    $result = $stmt->get_result();

                    if ($result && $result->num_rows > 0) {
                        $data_pembagian_info = $result->fetch_assoc();

                        // Tentukan nama yang akan ditampilkan, prioritaskan nama_warga jika ada
                        $nama_penerima_display = !empty($data_pembagian_info['nama_warga']) ? $data_pembagian_info['nama_warga'] : htmlspecialchars($data_pembagian_info['nama_pembagian']);

                        // Gunakan is_used dari tabel 'data' untuk menentukan status utama
                        // atau status_ambil dari tabel 'peserta' jika itu yang menjadi patokan utama
                        // Saya akan gunakan is_used dari tabel 'data' karena itu yang diupdate di markAsTaken
                        if ($data_pembagian_info['is_used'] == 1) { // is_used adalah TINYINT(1) untuk 0 atau 1
                            $message = "Daging sudah DIambil oleh " . $nama_penerima_display . ".";
                            $scan_result_status = 'already_taken';
                        } else {
                            $message = "Daging BELUM diambil oleh " . $nama_penerima_display . ".";
                            $scan_result_status = 'not_taken';
                        }
                    } else {
                        $message = "QR Code tidak valid atau data pembagian tidak ditemukan.";
                        $scan_result_status = 'invalid';
                    }
                    $stmt->close();
                }
            } else {
                $message = "Format QR Code tidak dikenali. Harap masukkan format 'ID_Pembagian:X'.";
                $scan_result_status = 'invalid_format';
            }
        }
    } elseif (isset($_POST['mark_as_taken']) && isset($_POST['id_pembagian_to_mark'])) { // Permintaan "Tandai Sudah Diambil"
        $id_pembagian_to_mark = intval($_POST['id_pembagian_to_mark']);
        $id_peserta_to_mark = isset($_POST['id_peserta_to_mark']) ? intval($_POST['id_peserta_to_mark']) : null;
        $original_qr_code_value = trim($_POST['original_qr_code_value'] ?? ''); // Untuk mengisi ulang input field setelah submit

        // Simpan juga untuk ditampilkan kembali di textarea
        $qr_code_value_input_display = $original_qr_code_value;

        if (markAsTaken($conn, $id_pembagian_to_mark, $id_peserta_to_mark)) {
            $message = "Status pengambilan berhasil diperbarui menjadi 'Sudah Diambil'.";
            $scan_result_status = 'success_update'; // Status baru setelah update
            
            // Ambil ulang data setelah update untuk menampilkan status terbaru
            if (preg_match('/^ID_Pembagian:(\d+)$/', $original_qr_code_value, $matches_rescan)) {
                $id_pembagian_rescan = intval($matches_rescan[1]);
                $stmt_rescan = $conn->prepare("SELECT
                                                    d.id_pembagian,
                                                    d.id_peserta,
                                                    d.nama AS nama_pembagian,
                                                    d.is_used,
                                                    p.level,
                                                    p.jumlah_daging_kg,
                                                    w.nama AS nama_warga,
                                                    p.status_ambil
                                                FROM
                                                    data d
                                                LEFT JOIN
                                                    peserta p ON d.id_peserta = p.id_peserta
                                                LEFT JOIN
                                                    warga w ON p.nik = w.nik
                                                WHERE
                                                    d.id_pembagian = ?");
                if ($stmt_rescan) {
                    $stmt_rescan->bind_param("i", $id_pembagian_rescan);
                    $stmt_rescan->execute();
                    $result_rescan = $stmt_rescan->get_result();
                    if ($result_rescan && $result_rescan->num_rows > 0) {
                        $data_pembagian_info = $result_rescan->fetch_assoc();
                        // Update nama_penerima_display juga setelah rescan
                        $nama_penerima_display = !empty($data_pembagian_info['nama_warga']) ? $data_pembagian_info['nama_warga'] : htmlspecialchars($data_pembagian_info['nama_pembagian']);
                    }
                    $stmt_rescan->close();
                }
            }
        } else {
            $message = "Gagal memperbarui status pengambilan. Silakan coba lagi.";
            $scan_result_status = 'error';
        }
    }
}

$conn->close(); // Tutup koneksi setelah semua operasi database selesai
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
        }
        .container {
            max-width: 500px;
            margin: 50px auto;
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            padding: 30px;
            text-align: center;
        }
        h2 {
            color: #00796b;
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #00796b;
            padding-bottom: 10px;
        }
        .message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-weight: 600;
            text-align: center;
            font-size: 1.1em;
        }
        .message.success { /* For 'not_taken' (ready to take) and 'success_update' */
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .message.warning { /* For 'already_taken' */
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }
        .message.error { /* For 'invalid', 'invalid_format', 'empty_input', 'error' */
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 600;
            color: #555;
            text-align: left; /* Align label to left */
        }
        .form-group input[type="text"],
        .form-group textarea {
            width: calc(100% - 22px);
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 8px;
            font-size: 16px;
            box-sizing: border-box;
        }
        .form-group button[type="submit"] {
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
        .form-group button[type="submit"]:hover {
            background-color: #0056b3;
        }

        /* Styling untuk Tabel Hasil */
        .result-details {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #eee;
            text-align: left;
        }
        .result-details h3 {
            color: #00796b;
            margin-bottom: 15px;
            font-size: 20px;
        }
        .result-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            background-color: #fcfcfc;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            overflow: hidden; /* For rounded corners on table */
        }
        .result-table th,
        .result-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }
        .result-table th {
            background-color: #e8f5e9; /* Light green for headers */
            color: #004d40;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 0.9em;
        }
        .result-table tr:nth-child(even) {
            background-color: #f7f7f7;
        }
        .result-table tr:hover {
            background-color: #e0f2f1; /* Light teal on hover */
        }
        .result-table td:first-child {
            font-weight: 600;
            color: #444;
        }
        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 5px;
            font-weight: 700;
            font-size: 0.9em;
            text-transform: uppercase;
        }
        .status-badge.taken {
            background-color: #ffe0b2; /* Light orange for "Sudah Diambil" */
            color: #e65100;
            border: 1px solid #ffcc80;
        }
        .status-badge.not-taken {
            background-color: #d4edda; /* Light green for "Belum Diambil" */
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .mark-button {
            background-color: #28a745; /* Hijau untuk tombol ambil */
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
            transition: background-color 0.3s ease;
            font-weight: 600;
            width: 100%;
            margin-top: 20px;
        }
        .mark-button:hover {
            background-color: #218838;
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
    </style>
</head>
<body>
    <div class="container">
        <h2>Verifikasi QR Code</h2>

        <?php if (!empty($message)): ?>
            <div class="message
                <?php
                    if ($scan_result_status == 'not_taken' || $scan_result_status == 'success_update') { echo 'success'; } // for 'not_taken' status
                    else if ($scan_result_status == 'already_taken') { echo 'warning'; }
                    else { echo 'error'; } // For 'invalid', 'invalid_format', 'empty_input', 'error'
                ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <form action="verify_qr.php" method="POST">
            <div class="form-group">
                <label for="qr_code_value">Masukkan Nilai QR Code:</label>
                <textarea id="qr_code_value" name="qr_code_value" rows="3" placeholder="Tempelkan hasil scan QR Code atau ketik manual..." required><?php echo htmlspecialchars($qr_code_value_input_display); ?></textarea>
            </div>
            <div class="form-group">
                <button type="submit">Verifikasi QR</button>
            </div>
        </form>

        <?php if ($data_pembagian_info && ($scan_result_status == 'not_taken' || $scan_result_status == 'already_taken' || $scan_result_status == 'success_update')): ?>
            <div class="result-details">
                <h3>Detail Pembagian Daging:</h3>
                <table class="result-table">
                    <tr>
                        <th>Informasi</th>
                        <th>Detail</th>
                    </tr>
                    <tr>
                        <td>ID Pembagian</td>
                        <td><?php echo htmlspecialchars($data_pembagian_info['id_pembagian']); ?></td>
                    </tr>
                    <?php if (!empty($data_pembagian_info['id_peserta'])): // Hanya tampilkan jika ini peserta terdaftar ?>
                    <tr>
                        <td>ID Peserta</td>
                        <td><?php echo htmlspecialchars($data_pembagian_info['id_peserta']); ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr>
                        <td>Nama Penerima</td>
                        <td><?php echo htmlspecialchars($nama_penerima_display); ?></td>
                    </tr>
                    <tr>
                        <td>Level Penerima</td>
                        <td><?php echo htmlspecialchars($data_pembagian_info['level'] ?? 'Umum'); ?></td>
                    </tr>
                    <tr>
                        <td>Jumlah Daging</td>
                        <td><?php echo htmlspecialchars($data_pembagian_info['jumlah_daging_kg'] ?? 'N/A'); ?> kg</td>
                    </tr>
                    <tr>
                        <td>Status Pengambilan</td>
                        <td>
                            <span class="status-badge <?php echo ($data_pembagian_info['is_used'] == 1) ? 'taken' : 'not-taken'; ?>">
                                <?php echo ($data_pembagian_info['is_used'] == 1) ? 'Sudah Diambil' : 'Belum Diambil'; ?>
                            </span>
                        </td>
                    </tr>
                </table>

                <?php if ($data_pembagian_info['is_used'] == 0 && $scan_result_status == 'not_taken'): ?>
                    <form action="verify_qr.php" method="POST">
                        <input type="hidden" name="mark_as_taken" value="1">
                        <input type="hidden" name="id_pembagian_to_mark" value="<?php echo htmlspecialchars($data_pembagian_info['id_pembagian']); ?>">
                        <input type="hidden" name="id_peserta_to_mark" value="<?php echo htmlspecialchars($data_pembagian_info['id_peserta'] ?? ''); ?>">
                        <input type="hidden" name="original_qr_code_value" value="<?php echo htmlspecialchars($qr_code_value_input_display); ?>">
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <a href="dashboard_admin.php" class="back-link">Kembali ke Dashboard</a>
    </div>
</body>
</html>