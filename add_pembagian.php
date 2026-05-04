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
$peserta_list = []; // Akan digunakan untuk dropdown

// Ambil daftar peserta dari tabel 'peserta' dan 'warga' untuk dropdown
// Sertakan juga level, jumlah_daging_kg, dan nama dari warga
$stmt_peserta_dropdown = $conn->prepare("SELECT p.id_peserta, p.level, p.jumlah_daging_kg, p.nik, w.nama AS nama_warga FROM peserta p LEFT JOIN warga w ON p.nik = w.nik ORDER BY p.id_peserta ASC");
$stmt_peserta_dropdown->execute();
$res_peserta = $stmt_peserta_dropdown->get_result();

if ($res_peserta) {
    while ($row = $res_peserta->fetch_assoc()) {
        $peserta_list[] = $row;
    }
}
$stmt_peserta_dropdown->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_peserta = $_POST['id_peserta'] ?? null;
    $nama_penerima_umum = trim($_POST['nama_penerima_umum'] ?? '');
    $level_input = trim($_POST['level_penerima'] ?? '');
    $jumlah_daging_input = floatval($_POST['jumlah_daging_kg'] ?? 0); // Pastikan float

    $is_used = 0; // Default: belum diambil

    $final_id_peserta = empty($id_peserta) ? NULL : $id_peserta;
    $final_nama_penerima = '';
    $final_level_penerima = '';
    $final_jumlah_daging_kg = 0;

    // --- Logika Penentuan Data Final ---
    if (!empty($id_peserta)) {
        // Jika ID Peserta dipilih, ambil data dari tabel peserta dan warga
        $stmt_peserta_data = $conn->prepare("SELECT p.level, p.jumlah_daging_kg, w.nama FROM peserta p LEFT JOIN warga w ON p.nik = w.NIK WHERE p.id_peserta = ?");
        $stmt_peserta_data->bind_param("i", $id_peserta);
        $stmt_peserta_data->execute();
        $result_peserta_data = $stmt_peserta_data->get_result();

        if ($result_peserta_data && $result_peserta_data->num_rows > 0) {
            $row_peserta_data = $result_peserta_data->fetch_assoc();
            $final_nama_penerima = $row_peserta_data['nama'] ?? ''; // Nama dari warga
            $final_level_penerima = $row_peserta_data['level'];
            $final_jumlah_daging_kg = $row_peserta_data['jumlah_daging_kg'];
        } else {
            $message = "ID Peserta tidak ditemukan.";
            // Hentikan proses jika peserta tidak valid
            // Go to HTML part to display message
        }
        $stmt_peserta_data->close();
    } else {
        // Jika penerima umum
        $final_nama_penerima = $nama_penerima_umum;
        // Default level dan jumlah daging jika tidak diisi untuk penerima umum
        $final_level_penerima = !empty($level_input) ? $level_input : 'Warga'; // Default 'Warga'
        $final_jumlah_daging_kg = $jumlah_daging_input > 0 ? $jumlah_daging_input : 1.0; // Default 1.0 kg
    }

    // --- Validasi Input Akhir ---
    if (empty($final_nama_penerima)) {
        $message = "Nama penerima tidak boleh kosong.";
    } elseif (empty($final_level_penerima)) {
        $message = "Level penerima tidak boleh kosong.";
    } elseif (!is_numeric($final_jumlah_daging_kg) || $final_jumlah_daging_kg <= 0) {
        $message = "Jumlah daging harus angka positif.";
    } else {
        // Data siap untuk di-insert ke tabel 'data'
        $stmt = $conn->prepare("INSERT INTO data (id_peserta, nama, is_used, qrcode_path) VALUES (?, ?, ?, ?)");
        $qrcode_path = ''; // Placeholder, akan diupdate setelah insert

        // Bind parameter. s:string, i:integer. NULL untuk id_peserta jika kosong.
        // Jika $final_id_peserta adalah NULL, maka bind_param harus menggunakan "s" (string) atau "b" (blob) untuk NULL
        // Atau, bisa juga menggunakan teknik array untuk bind_param
        if ($final_id_peserta === NULL) {
            $stmt->bind_param("siss", $null_id_peserta, $final_nama_penerima, $is_used, $qrcode_path);
            $null_id_peserta = NULL; // Tetapkan variabel untuk bind_param
        } else {
            $stmt->bind_param("isss", $final_id_peserta, $final_nama_penerima, $is_used, $qrcode_path);
        }

        if ($stmt->execute()) {
            $last_id = $conn->insert_id; // Dapatkan ID yang baru saja diinsert

            // Generate QR Code
            $qr_data = "ID_Pembagian:" . $last_id; // Data yang akan dienkripsi di QR Code
            $qr_file = 'qrcodes/pembagian_' . $last_id . '.png'; // Nama file QR Code

            // Pastikan folder qrcodes ada
            if (!file_exists('qrcodes')) {
                mkdir('qrcodes', 0777, true); // Buat folder jika belum ada
            }

            QRcode::png($qr_data, $qr_file, QR_ECLEVEL_L, 4); // Buat QR Code

            // Update record dengan path QR Code
            $update_stmt = $conn->prepare("UPDATE data SET qrcode_path = ? WHERE id_pembagian = ?");
            $update_stmt->bind_param("si", $qr_file, $last_id);
            if ($update_stmt->execute()) {
                $message = "Data pembagian daging berhasil ditambahkan dan QR Code digenerate!";
                // Redirect untuk mencegah double submit
                header("Location: add_pembagian.php?status=success&message=" . urlencode($message));
                exit();
            } else {
                $message = "Data pembagian daging berhasil ditambahkan, tetapi gagal menyimpan QR Code path: " . $update_stmt->error;
                // Opsional: Hapus file QR jika path gagal disimpan
                if (file_exists($qr_file)) {
                    unlink($qr_file);
                }
            }
            $update_stmt->close();

        } else {
            $message = "Error: " . $stmt->error;
        }
        $stmt->close();
    }
}

// Tampilkan pesan dari redirect setelah berhasil
if (isset($_GET['status']) && $_GET['status'] == 'success' && isset($_GET['message'])) {
    $message = htmlspecialchars($_GET['message']);
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Data Pembagian Daging</title>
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
        .form-group button[type="submit"] { /* Ubah input submit menjadi button */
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
        .form-group button[type="submit"]:hover { /* Ubah input submit menjadi button */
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

        /* Styling tambahan untuk membedakan input peserta/umum */
        #general_recipient_fields {
            display: none; /* Sembunyikan secara default */
            border: 1px dashed #ddd;
            padding: 15px;
            margin-top: 20px;
            border-radius: 8px;
            background-color: #f9f9f9;
        }
        #general_recipient_fields .form-group {
            margin-bottom: 10px;
        }
        #general_recipient_fields h3 {
            margin-top: 0;
            color: #007bff;
            font-size: 1.2em;
            margin-bottom: 15px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Tambah Data Pembagian Daging</h2>

        <?php if (!empty($message)): ?>
            <div class="message <?php echo strpos($message, 'berhasil') !== false ? 'success' : 'error'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <form action="add_pembagian.php" method="POST">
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
                            data-nama-warga="<?php echo htmlspecialchars($peserta['nama_warga']); ?>"
                        >
                            <?php echo htmlspecialchars("ID: " . $peserta['id_peserta'] . " | Nama: " . ($peserta['nama_warga'] ?? 'N/A') . " | Level: " . $peserta['level'] . " | Daging: " . $peserta['jumlah_daging_kg'] . " kg"); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small>Pilih ini jika penerima adalah peserta kurban terdaftar.</small>
            </div>

            

            <div class="form-group">
                <button type="submit">Tambah Data Pembagian Daging</button>
            </div>
        </form>

        <a href="dashboard_admin.php" class="back-link">Kembali ke Dashboard</a>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const idPesertaSelect = document.getElementById('id_peserta');
            const generalRecipientFields = document.getElementById('general_recipient_fields');
            const namaPenerimaUmumInput = document.getElementById('nama_penerima_umum');
            const levelPenerimaSelect = document.getElementById('level_penerima');
            const jumlahDagingKgInput = document.getElementById('jumlah_daging_kg');

            function toggleGeneralRecipientFields() {
                if (idPesertaSelect.value === "") {
                    // Jika "Pilih Peserta Terdaftar" dipilih (value kosong), tampilkan field untuk penerima umum
                    generalRecipientFields.style.display = 'block';
                    namaPenerimaUmumInput.setAttribute('required', 'required');
                    levelPenerimaSelect.setAttribute('required', 'required');
                    jumlahDagingKgInput.setAttribute('required', 'required');
                    // Pastikan input umum kosong saat beralih ke mode umum
                    namaPenerimaUmumInput.value = '';
                    levelPenerimaSelect.value = '';
                    jumlahDagingKgInput.value = '';

                } else {
                    // Jika peserta dipilih, sembunyikan field umum dan kosongkan/hapus required
                    generalRecipientFields.style.display = 'none';

                    namaPenerimaUmumInput.removeAttribute('required');
                    levelPenerimaSelect.removeAttribute('required');
                    jumlahDagingKgInput.removeAttribute('required');

                    // Opsional: Isi nama penerima umum dengan nama peserta yang dipilih
                    const selectedOption = idPesertaSelect.options[idPesertaSelect.selectedIndex];
                    const namaWarga = selectedOption.getAttribute('data-nama-warga');
                    const levelPeserta = selectedOption.getAttribute('data-level');
                    const jumlahDagingPeserta = selectedOption.getAttribute('data-jumlah-daging');

                    // Anda bisa memilih untuk mengisi input umum dengan data peserta,
                    // meskipun fieldnya disembunyikan, ini hanya untuk membantu backend.
                    namaPenerimaUmumInput.value = namaWarga;
                    levelPenerimaSelect.value = levelPeserta; // Tidak digunakan langsung jika peserta dipilih
                    jumlahDagingKgInput.value = jumlahDagingPeserta; // Tidak digunakan langsung jika peserta dipilih
                }
            }

            // Panggil fungsi saat halaman pertama kali dimuat
            toggleGeneralRecipientFields();

            // Panggil fungsi setiap kali pilihan ID Peserta berubah
            idPesertaSelect.addEventListener('change', toggleGeneralRecipientFields);
        });
    </script>
</body>
</html>