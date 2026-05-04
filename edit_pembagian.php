<?php
session_start();
include 'db_connect.php'; // Pastikan file ini ada dan koneksi berhasil
include 'phpqrcode/qrlib.php'; // Sertakan library QR Code

// Pastikan pengguna sudah login
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

$message = '';
$data_pembagian = null; // Ini akan menampung data pembagian dari tabel 'data'
$peserta_data_from_join = null; // Ini akan menampung data level/daging dari tabel 'peserta' jika id_peserta ada
$peserta_list = [];

// Ambil daftar peserta dari tabel 'peserta' untuk dropdown
// Gabungkan dengan tabel 'warga' untuk mendapatkan nama dan status_ambil
$res_peserta = $conn->query("SELECT p.id_peserta, p.level, p.jumlah_daging_kg, p.nik, w.nama, p.status_ambil FROM peserta p LEFT JOIN warga w ON p.nik = w.NIK ORDER BY p.id_peserta ASC");
if ($res_peserta) {
    while ($row = $res_peserta->fetch_assoc()) {
        $peserta_list[] = $row;
    }
}

// Tangani GET request untuk menampilkan form dengan data yang sudah ada
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $id_pembagian = $_GET['id'];

    // Ambil data dari tabel 'data'
    $stmt = $conn->prepare("SELECT id_pembagian, id_peserta, nama, is_used, qrcode_path FROM data WHERE id_pembagian = ?");

    if ($stmt === false) {
        die("Error preparing statement (GET): " . $conn->error);
    }

    $stmt->bind_param("i", $id_pembagian);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $data_pembagian = $result->fetch_assoc();

        // Ambil data peserta terdaftar jika ada id_peserta
        if (!empty($data_pembagian['id_peserta'])) {
            $stmt_peserta_join = $conn->prepare("SELECT p.level, p.jumlah_daging_kg, p.status_ambil FROM peserta p WHERE p.id_peserta = ?");
            if ($stmt_peserta_join === false) {
                die("Error preparing statement (peserta join): " . $conn->error);
            }
            $stmt_peserta_join->bind_param("i", $data_pembagian['id_peserta']);
            $stmt_peserta_join->execute();
            $result_peserta_join = $stmt_peserta_join->get_result();
            if ($result_peserta_join->num_rows > 0) {
                $peserta_data_from_join = $result_peserta_join->fetch_assoc();
            }
            $stmt_peserta_join->close();

            // Untuk peserta terdaftar, status checkbox diambil dari status_ambil di tabel peserta
            $data_pembagian['checkbox_status'] = ($peserta_data_from_join['status_ambil'] === 'sudah') ? 1 : 0;
            $data_pembagian['checkbox_disabled'] = false; // Checkbox bisa diubah untuk peserta terdaftar

            // Untuk form, kosongkan field umum jika ini peserta terdaftar
            $data_pembagian['nama_penerima_umum_form'] = '';
            // Data level dan jumlah daging untuk peserta terdaftar akan diambil dari data-attribut di opsi dropdown
            $data_pembagian['level_penerima_form'] = $peserta_data_from_join['level'] ?? '';
            $data_pembagian['jumlah_daging_final_kg_form'] = $peserta_data_from_join['jumlah_daging_kg'] ?? '';
            $data_pembagian['initial_display_general_fields'] = 'none'; // Sembunyikan field umum saat pertama load
            $data_pembagian['nama_penerima_umum_required_php'] = false; // Kontrol required dari PHP

        } else {
            // Jika penerima umum
            $peserta_data_from_join = [
                'level' => '',
                'jumlah_daging_kg' => 0,
                'status_ambil' => 'belum' // Default value, tidak relevan untuk penerima umum
            ];
            // Untuk penerima umum, status checkbox diambil dari is_used di tabel data
            $data_pembagian['checkbox_status'] = ($data_pembagian['is_used'] == 1) ? 1 : 0;
            $data_pembagian['checkbox_disabled'] = true; // Checkbox dinonaktifkan untuk penerima umum

            // Isi variabel untuk tampilan form
            $data_pembagian['nama_penerima_umum_form'] = $data_pembagian['nama']; // Nama dari tabel 'data'
            
            // --- PENTING: UNTUK PENERIMA UMUM, LEVEL DAN JUMLAH DAGING SELALU KOSONG DI FORM ---
            // Karena nilai ini hanya untuk QR dan tidak tersimpan di DB
            $data_pembagian['level_penerima_form'] = ''; 
            $data_pembagian['jumlah_daging_final_kg_form'] = ''; 

            $data_pembagian['initial_display_general_fields'] = 'block'; // Tampilkan field umum saat pertama load
            $data_pembagian['nama_penerima_umum_required_php'] = true; // Nama penerima umum wajib diisi dari PHP
        }

    } else {
        $message = "Data pembagian tidak ditemukan.";
    }
    $stmt->close();

    // Tambahkan pesan dari GET jika ada (setelah redirect dari POST)
    if (isset($_GET['msg'])) {
        $message = htmlspecialchars($_GET['msg']);
    }

} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Tangani POST request untuk update data
    $id_pembagian = $_POST['id_pembagian'] ?? null;
    $id_peserta_selected = $_POST['id_peserta'] ?? null; // ID dari dropdown peserta
    $nama_penerima_umum_input = trim($_POST['nama_penerima_umum'] ?? '');
    $level_input_umum = trim($_POST['level_penerima'] ?? ''); // Input level untuk penerima umum
    $jumlah_daging_input_umum = $_POST['jumlah_daging_kg'] ?? 0; // Input jumlah daging untuk penerima umum
    $is_used_checkbox_from_form = isset($_POST['is_used']) ? 1 : 0; // Nilai dari checkbox form

    // Validasi id_pembagian harus ada
    if (empty($id_pembagian)) {
        $message = "ID Pembagian tidak ditemukan untuk update.";
    } else {
        // Dapatkan data pembagian yang lama untuk mendapatkan qrcode_path dan is_used saat ini (dari DB, bukan dari form)
        $old_qrcode_path = '';
        $current_is_used_from_db = 0; // Untuk QR string
        $old_id_peserta = null;
        $current_status_ambil_for_qr = 'belum'; // Default untuk QR string

        $stmt_old_data = $conn->prepare("SELECT id_peserta, qrcode_path, is_used FROM data WHERE id_pembagian = ?");
        if ($stmt_old_data === false) {
            die("Error preparing statement (old data): " . $conn->error);
        }
        $stmt_old_data->bind_param("i", $id_pembagian);
        $stmt_old_data->execute();
        $result_old_data = $stmt_old_data->get_result();
        if ($result_old_data->num_rows > 0) {
            $old_data_row = $result_old_data->fetch_assoc();
            $old_qrcode_path = $old_data_row['qrcode_path'];
            $current_is_used_from_db = $old_data_row['is_used']; // ini penting, ambil is_used yang ada di DB
            $old_id_peserta = $old_data_row['id_peserta'];
        }
        $stmt_old_data->close();

        // Inisialisasi variabel final untuk disimpan ke tabel 'data'
        $final_id_peserta_to_save = null; // Default to NULL
        $final_nama_penerima_to_save = '';
        $final_level_for_qr = ''; // Untuk QR code
        $final_jumlah_daging_for_qr = 0; // Untuk QR code

        // --- Logika Penentuan Data Final untuk disimpan ke 'data' dan untuk QR ---
        if (!empty($id_peserta_selected)) {
            // Jika ID Peserta dipilih, ambil data dari tabel peserta
            $final_id_peserta_to_save = $id_peserta_selected; // Set final_id_peserta
            $stmt_peserta_data = $conn->prepare("SELECT p.level, p.jumlah_daging_kg, p.status_ambil, w.nama FROM peserta p LEFT JOIN warga w ON p.nik = w.NIK WHERE p.id_peserta = ?");
            if ($stmt_peserta_data === false) {
                die("Error preparing statement (peserta data for save): " . $conn->error);
            }
            $stmt_peserta_data->bind_param("i", $id_peserta_selected);
            $stmt_peserta_data->execute();
            $result_peserta_data = $stmt_peserta_data->get_result();

            if ($result_peserta_data && $result_peserta_data->num_rows > 0) {
                $row_peserta_data = $result_peserta_data->fetch_assoc();
                $final_nama_penerima_to_save = $row_peserta_data['nama'] ?? '';
                $final_level_for_qr = $row_peserta_data['level']; // Untuk QR
                $final_jumlah_daging_for_qr = $row_peserta_data['jumlah_daging_kg']; // Untuk QR
                // Ambil status_ambil terbaru dari DB (jika tidak ada update, ini akan jadi nilai lama)
                $current_status_ambil_for_qr = $row_peserta_data['status_ambil'];
            } else {
                $message = "ID Peserta tidak ditemukan.";
            }
            $stmt_peserta_data->close();
        } else {
            // Jika penerima umum (ID Peserta kosong)
            $final_nama_penerima_to_save = $nama_penerima_umum_input;
            $final_level_for_qr = $level_input_umum; // Ambil dari input form (untuk QR)
            $final_jumlah_daging_for_qr = $jumlah_daging_input_umum; // Ambil dari input form (untuk QR)
            // Untuk penerima umum, status_ambil_for_qr akan menggunakan current_is_used_from_db
            $current_status_ambil_for_qr = ($current_is_used_from_db == 1) ? 'sudah' : 'belum';
        }

        // --- Validasi Input Akhir (PHP side) ---
        $validation_error = false;
        if (empty($final_nama_penerima_to_save) && empty($id_peserta_selected)) {
            // Jika tidak ada peserta dipilih DAN nama penerima umum kosong
            $message = "Nama penerima tidak boleh kosong untuk penerima umum.";
            $validation_error = true;
        } elseif (empty($id_peserta_selected) && empty($final_level_for_qr)) {
            // Jika penerima umum, level harus diisi untuk QR code
            $message = "Level penerima umum tidak boleh kosong.";
            $validation_error = true;
        } elseif (empty($id_peserta_selected) && (!is_numeric($final_jumlah_daging_for_qr) || $final_jumlah_daging_for_qr <= 0)) {
            // Jika penerima umum, jumlah daging harus angka positif untuk QR code
            $message = "Jumlah daging untuk umum harus angka positif.";
            $validation_error = true;
        }

        if (!$validation_error) {
            // Re-generate QR code
            $qr_data = "ID_Pembagian: " . $id_pembagian . "\n";
            if (!empty($final_id_peserta_to_save)) {
                $qr_data .= "ID_Peserta: " . $final_id_peserta_to_save . "\n";
            }
            $qr_data .= "Nama: " . $final_nama_penerima_to_save . "\n";
            $qr_data .= "Level: " . $final_level_for_qr . "\n";
            $qr_data .= "Daging: " . $final_jumlah_daging_for_qr . " kg\n";
            // Status di QR mengikuti logika pengambilan yang sebenarnya (status_ambil atau is_used dari DB)
            $qr_data .= "Status Ambil: " . $current_status_ambil_for_qr;

            $qr_code_dir = 'qrcodes/';
            if (!file_exists($qr_code_dir)) {
                mkdir($qr_code_dir, 0777, true);
            }
            $qr_code_file = $qr_code_dir . 'qr_pembagian_' . $id_pembagian . '.png';
            QRcode::png($qr_data, $qr_code_file, QR_ECLEVEL_L, 4);
            $qrcode_path = $qr_code_file;

            // Transaksi untuk memastikan semua berhasil atau gagal semua
            $conn->begin_transaction();
            try {
                // 1. UPDATE data di tabel 'data' (id_peserta, nama, qrcode_path)
                // PENTING: is_used TIDAK di-update di sini!
                $stmt = $conn->prepare("UPDATE data SET id_peserta = ?, nama = ?, qrcode_path = ? WHERE id_pembagian = ?");
                if ($stmt === false) {
                    throw new Exception("Error preparing statement (UPDATE data): " . $conn->error);
                }
                $stmt->bind_param("sssi", $final_id_peserta_to_save, $final_nama_penerima_to_save, $qrcode_path, $id_pembagian);
                if (!$stmt->execute()) {
                    throw new Exception("Error updating 'data' table: " . $stmt->error);
                }
                $stmt->close();

                // 2. UPDATE status_ambil di tabel 'peserta' (HANYA JIKA id_peserta TERPILIH)
                // Ini adalah TRUE status pengambilan untuk peserta terdaftar
                if (!empty($final_id_peserta_to_save)) {
                    $status_ambil_value = $is_used_checkbox_from_form == 1 ? 'sudah' : 'belum'; // Menggunakan nilai dari checkbox form
                    $stmt_peserta_status = $conn->prepare("UPDATE peserta SET status_ambil = ? WHERE id_peserta = ?");
                    if ($stmt_peserta_status === false) {
                        throw new Exception("Error preparing statement (UPDATE peserta): " . $conn->error);
                    }
                    $stmt_peserta_status->bind_param("si", $status_ambil_value, $final_id_peserta_to_save);
                    if (!$stmt_peserta_status->execute()) {
                        throw new Exception("Error updating 'peserta' status_ambil: " . $stmt_peserta_status->error);
                    }
                    $stmt_peserta_status->close();
                }

                $conn->commit(); // Commit transaksi jika semua berhasil
                $message_success = "Data pembagian daging berhasil diperbarui!"; // Gunakan variabel berbeda untuk pesan sukses

                // Redirect ke halaman yang sama dengan pesan sukses
                header("Location: edit_pembagian.php?id=" . $id_pembagian . "&msg=" . urlencode($message_success));
                exit();


            } catch (Exception $e) {
                $conn->rollback(); // Rollback jika ada error
                $message = "Terjadi kesalahan saat memperbarui data: " . $e->getMessage();
            }
        }
    }
} else {
    // If there's a message from redirect after POST (for initial GET request with msg)
    if (isset($_GET['msg'])) {
        $message = htmlspecialchars($_GET['msg']);
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Data Pembagian Daging</title>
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
        .form-group input[type="checkbox"] {
            margin-right: 10px;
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

        #general_recipient_fields {
            border: 1px dashed #ddd;
            padding: 15px;
            margin-top: 20px;
            border-radius: 8px;
            background-color: #f9f9f9;
        }
        #general_recipient_fields h3 {
            margin-top: 0;
            color: #007bff;
            font-size: 1.2em;
            margin-bottom: 15px;
        }
        .qrcode-display {
            text-align: center;
            margin-top: 20px;
            padding: 15px;
            border: 1px solid #eee;
            border-radius: 8px;
            background-color: #fcfcfc;
        }
        .qrcode-display img {
            max-width: 150px;
            height: auto;
            border: 1px solid #ddd;
            padding: 5px;
            background-color: white;
            border-radius: 5px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Edit Data Pembagian Daging</h2>

        <?php if (!empty($message)): ?>
            <div class="message <?php echo strpos($message, 'berhasil') !== false ? 'success' : 'error'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <?php if ($data_pembagian): ?>
            <form action="edit_pembagian.php" method="POST">
                <input type="hidden" name="id_pembagian" value="<?php echo htmlspecialchars($data_pembagian['id_pembagian']); ?>">

                <div class="form-group">
                    <label for="id_peserta">Pilih Peserta Terdaftar (Opsional):</label>
                    <select id="id_peserta" name="id_peserta">
                        <option value="">-- Pilih Peserta Terdaftar --</option>
                        <?php foreach ($peserta_list as $peserta): ?>
                            <option
                                value="<?php echo htmlspecialchars($peserta['id_peserta']); ?>"
                                data-level="<?php echo htmlspecialchars($peserta['level']); ?>"
                                data-jumlah-daging="<?php echo htmlspecialchars($peserta['jumlah_daging_kg']); ?>"
                                data-nik="<?php echo htmlspecialchars($peserta['nik']); ?>"
                                data-nama="<?php echo htmlspecialchars($peserta['nama']); ?>"
                                data-status-ambil="<?php echo htmlspecialchars($peserta['status_ambil']); ?>"
                                <?php echo ($data_pembagian['id_peserta'] == $peserta['id_peserta']) ? 'selected' : ''; ?>
                            >
                                <?php echo htmlspecialchars("ID: " . $peserta['id_peserta'] . " | Nama: " . ($peserta['nama'] ?? 'N/A') . " | Level: " . $peserta['level'] . " | Daging: " . $peserta['jumlah_daging_kg'] . " kg"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small>Pilih ini jika penerima adalah peserta kurban terdaftar.</small>
                </div>

                <div id="general_recipient_fields" style="display: <?php echo $data_pembagian['initial_display_general_fields']; ?>;">
                    <h3>Untuk Penerima Umum <span style="color: red; font-size: 0.9em;">(Level & Daging Hanya untuk QR)</span></h3>
                    <div class="form-group">
                        <label for="nama_penerima_umum">Nama Penerima Umum:</label>
                        <input type="text" id="nama_penerima_umum" name="nama_penerima_umum" placeholder="Masukkan nama penerima umum"
                               value="<?php echo htmlspecialchars($data_pembagian['nama_penerima_umum_form'] ?? ''); ?>"
                               <?php echo ($data_pembagian['nama_penerima_umum_required_php'] ? 'required' : ''); ?>>
                        <small>Isi ini jika tidak memilih Peserta Terdaftar. Akan tersimpan di kolom 'nama' tabel 'data'.</small>
                    </div>
                    <div class="form-group">
                        <label for="level_penerima">Level Penerima Umum:</label>
                        <select id="level_penerima" name="level_penerima">
                            <option value="">-- Pilih Level --</option>
                            <option value="warga" <?php echo (($data_pembagian['level_penerima_form'] ?? '') == 'warga' ? 'selected' : ''); ?>>Warga</option>
                            <option value="panitia" <?php echo (($data_pembagian['level_penerima_form'] ?? '') == 'panitia' ? 'selected' : ''); ?>>Panitia</option>
                            <option value="berqurban" <?php echo (($data_pembagian['level_penerima_form'] ?? '') == 'berqurban' ? 'selected' : ''); ?>>Berqurban</option>
                        </select>
                        <small style="color: red;">Penting: Pilihan ini hanya untuk QR Code, tidak tersimpan di database untuk penerima umum.</small>
                    </div>
                    <div class="form-group">
                        <label for="jumlah_daging_kg">Jumlah Daging (kg) untuk Umum:</label>
                        <input type="number" id="jumlah_daging_kg" name="jumlah_daging_kg" step="0.1" min="0.1" placeholder="Misal: 1.5"
                               value="<?php echo htmlspecialchars($data_pembagian['jumlah_daging_final_kg_form'] ?? ''); ?>">
                        <small style="color: red;">Penting: Nilai ini hanya untuk QR Code, tidak tersimpan di database untuk penerima umum.</small>
                    </div>
                </div>

                <div class="form-group">
                    <input type="checkbox" id="is_used" name="is_used"
                           <?php echo ($data_pembagian['checkbox_status'] == 1) ? 'checked' : ''; ?>
                           <?php echo ($data_pembagian['checkbox_disabled']) ? 'disabled' : ''; ?>
                           >
                    <label for="is_used" style="display: inline;">Daging Sudah Diambil</label>
                    <?php if ($data_pembagian['checkbox_disabled']): ?>
                        <br><small style="color: red;">* Status ini diatur saat QR Code diunduh/dipindai (untuk penerima umum).</small>
                    <?php endif; ?>
                </div>

                <?php if (!empty($data_pembagian['qrcode_path']) && file_exists($data_pembagian['qrcode_path'])): ?>
                    <div class="qrcode-display">
                        <p>QR Code untuk Pembagian ini:</p>
                        <img src="<?php echo htmlspecialchars($data_pembagian['qrcode_path']); ?>" alt="QR Code Pembagian">
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <input type="submit" value="Simpan Perubahan">
                </div>
            </form>
        <?php else: ?>
            <p><?php echo $message; ?></p>
        <?php endif; ?>

        <a href="dashboard_admin.php" class="back-link">Kembali ke Dashboard</a>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const idPesertaSelect = document.getElementById('id_peserta');
            const generalRecipientFields = document.getElementById('general_recipient_fields');
            const namaPenerimaUmumInput = document.getElementById('nama_penerima_umum');
            const levelPenerimaSelect = document.getElementById('level_penerima');
            const jumlahDagingKgInput = document.getElementById('jumlah_daging_kg');
            const isUsedCheckbox = document.getElementById('is_used');

            // PHP initial values passed to JS for general recipient fields
            const initialNamaPenerimaUmum = "<?php echo htmlspecialchars($data_pembagian['nama_penerima_umum_form'] ?? ''); ?>";
            // Perubahan di sini: Level dan Jumlah Daging Umum tidak lagi diisi dari DB untuk penerima umum
            const initialLevelPenerima = ""; // <-- Selalu kosongkan ini
            const initialJumlahDaging = ""; // <-- Selalu kosongkan ini
            const initialIsPesertaSelected = "<?php echo !empty($data_pembagian['id_peserta']) ? 'true' : 'false'; ?>";
            const initialCheckboxDisabled = "<?php echo ($data_pembagian['checkbox_disabled']) ? 'true' : 'false'; ?>";
            const initialIsUsedStatus = <?php echo $data_pembagian['checkbox_status']; ?>;


            function toggleGeneralRecipientFields() {
                const isPesertaSelected = idPesertaSelect.value !== "";

                if (!isPesertaSelected) {
                    // Jika tidak ada peserta yang dipilih (penerima umum)
                    generalRecipientFields.style.display = 'block';
                    namaPenerimaUmumInput.setAttribute('required', 'required');
                    
                    // Untuk penerima umum, level dan jumlah daging TIDAK di-required karena mereka hanya untuk QR, bukan validasi DB
                    levelPenerimaSelect.removeAttribute('required');
                    jumlahDagingKgInput.removeAttribute('required');

                    // Set nilai awal field umum. Nama penerima umum diisi dari DB, level & daging selalu kosong.
                    namaPenerimaUmumInput.value = initialNamaPenerimaUmum;
                    levelPenerimaSelect.value = initialLevelPenerima; // Selalu kosong
                    jumlahDagingKgInput.value = initialJumlahDaging;   // Selalu kosong

                    // Checkbox is_used akan di-disabled untuk penerima umum
                    isUsedCheckbox.disabled = true;
                    // Status checkbox akan tetap dari data.is_used (yang diambil saat GET)
                    isUsedCheckbox.checked = (initialIsUsedStatus === 1); // Set berdasarkan initial PHP value
                } else {
                    // Jika peserta dipilih
                    generalRecipientFields.style.display = 'none';

                    // Kosongkan dan hapus 'required' untuk field penerima umum
                    namaPenerimaUmumInput.value = '';
                    levelPenerimaSelect.value = '';
                    jumlahDagingKgInput.value = '';

                    namaPenerimaUmumInput.removeAttribute('required');
                    levelPenerimaSelect.removeAttribute('required');
                    jumlahDagingKgInput.removeAttribute('required');

                    // Checkbox is_used akan di-enabled untuk peserta terdaftar
                    isUsedCheckbox.disabled = false;
                    // Update status checkbox berdasarkan data peserta yang dipilih
                    const selectedOption = idPesertaSelect.options[idPesertaSelect.selectedIndex];
                    const statusAmbilPeserta = selectedOption.dataset.statusAmbil; 
                    isUsedCheckbox.checked = (statusAmbilPeserta === 'sudah');
                }
            }

            // Panggil fungsi saat halaman dimuat untuk mengatur status awal form
            toggleGeneralRecipientFields();

            // Panggil fungsi saat dropdown peserta berubah
            idPesertaSelect.addEventListener('change', toggleGeneralRecipientFields);

            // Tambahkan event listener untuk mengisi nilai level dan jumlah daging saat memilih peserta
            idPesertaSelect.addEventListener('change', function() {
                const selectedOption = this.options[this.selectedIndex];
                
                if (this.value !== "") { // Jika peserta dipilih
                    const levelFromPeserta = selectedOption.dataset.level || '';
                    const jumlahDagingFromPeserta = selectedOption.dataset.jumlahDaging || '';
                    const statusAmbilPeserta = selectedOption.dataset.statusAmbil || 'belum'; // Ambil status_ambil

                    // Untuk peserta terdaftar, set level dan jumlah daging dari data-attribute
                    // levelPenerimaSelect.value = levelFromPeserta; // Tidak perlu set ini karena fieldnya hidden
                    // jumlahDagingKgInput.value = jumlahDagingFromPeserta; // Tidak perlu set ini karena fieldnya hidden

                    // Update checkbox status
                    isUsedCheckbox.checked = (statusAmbilPeserta === 'sudah');
                } else { // Jika kembali ke '-- Pilih Peserta Terdaftar --' (mode umum)
                    // Saat switch ke mode umum, isi kembali dengan nilai awal dari PHP (nama saja, level/daging kosong)
                    namaPenerimaUmumInput.value = initialNamaPenerimaUmum;
                    levelPenerimaSelect.value = initialLevelPenerima; // Selalu kosong
                    jumlahDagingKgInput.value = initialJumlahDaging;   // Selalu kosong

                    // Checkbox is_used kembali ke status awalnya untuk penerima umum (dari DB)
                    isUsedCheckbox.checked = (initialIsUsedStatus === 1);
                }
            });

            // Set initial state of checkbox based on PHP data
            // isUsedCheckbox.checked = (initialIsUsedStatus === 1); // Ini sudah ditangani di toggleGeneralRecipientFields
            // isUsedCheckbox.disabled = (initialCheckboxDisabled === 'true'); // Ini sudah ditangani di toggleGeneralRecipientFields

        });
    </script>
</body>
</html>