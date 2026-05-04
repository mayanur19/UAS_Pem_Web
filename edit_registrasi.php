<?php
session_start();
include 'db_connect.php'; // Pastikan file ini ada dan koneksi berhasil

// Pastikan pengguna sudah login
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

$id_peserta = null;
$registrasiData = null;
$wargaList = []; // Untuk dropdown NIK Warga

// Ambil daftar warga untuk dropdown NIK Warga Terkait
$sqlWarga = "SELECT NIK, nama FROM warga ORDER BY nama ASC";
$resultWarga = $conn->query($sqlWarga);
if ($resultWarga) {
    while ($rowWarga = $resultWarga->fetch_assoc()) {
        $wargaList[] = $rowWarga;
    }
}

// Cek apakah ada ID registrasi (id_peserta) yang dikirim melalui URL
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $id_peserta = $_GET['id'];

    // Ambil data registrasi yang akan diedit dari database
    // Menggunakan LEFT JOIN ke tabel 'warga' untuk mendapatkan nama warga
    $sql = "SELECT p.id_peserta, p.username, p.password, p.nik, p.level, p.nama,
                   w.nama AS nama_warga_terkait
            FROM registrasi p
            LEFT JOIN warga w ON p.nik = w.NIK
            WHERE p.id_peserta = ?";
    $stmt = $conn->prepare($sql);

    if ($stmt) {
        $stmt->bind_param("i", $id_peserta);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $registrasiData = $result->fetch_assoc();
            // Set nilai awal untuk NIK Warga Terkait di dropdown
            $selectedNik = $registrasiData['nik'];
        } else {
            $_SESSION['error_message'] = "Data registrasi tidak ditemukan.";
            header("Location: dashboard_admin.php");
            exit();
        }
        $stmt->close();
    } else {
        $_SESSION['error_message'] = "Terjadi kesalahan pada persiapan query: " . $conn->error;
        header("Location: dashboard_admin.php");
        exit();
    }
} else {
    $_SESSION['error_message'] = "ID registrasi tidak valid atau tidak diberikan.";
    header("Location: dashboard_admin.php");
    exit();
}

// Proses update data jika formulir disubmit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $level = $_POST['level'];
    $nik = !empty($_POST['nik_warga_terkait']) ? trim($_POST['nik_warga_terkait']) : null;
    $nama = trim($_POST['nama']); // Ambil nilai nama dari input field
    $password = $_POST['password']; // Ambil nilai password
    $id_peserta_update = $_POST['id_peserta']; // ID Peserta dari hidden field

    $errors = [];

    // Validasi input
    if (empty($username)) {
        $errors[] = "Username tidak boleh kosong.";
    }
    if (empty($nama)) {
        $errors[] = "Nama tidak boleh kosong.";
    }
    if (empty($level)) {
        $errors[] = "Level tidak boleh kosong.";
    }

    if (empty($errors)) {
        // Mulai transaksi
        $conn->begin_transaction();
        try {
            // Cek apakah username sudah ada (kecuali untuk akun yang sedang diedit)
            $sqlCheckUsername = "SELECT id_peserta FROM registrasi WHERE username = ? AND id_peserta != ?";
            $stmtCheckUsername = $conn->prepare($sqlCheckUsername);
            if ($stmtCheckUsername) {
                $stmtCheckUsername->bind_param("si", $username, $id_peserta_update);
                $stmtCheckUsername->execute();
                $resultCheckUsername = $stmtCheckUsername->get_result();
                if ($resultCheckUsername->num_rows > 0) {
                    $errors[] = "Username sudah ada. Mohon gunakan username lain.";
                }
                $stmtCheckUsername->close();
            } else {
                throw new Exception("Terjadi kesalahan pada persiapan query cek username: " . $conn->error);
            }

            // Jika tidak ada error validasi lain, lanjutkan update
            if (empty($errors)) {
                $sql_update = "UPDATE registrasi SET username = ?, nik = ?, nama = ?, level = ?";
                $params = "ssss";
                $values = [$username, $nik, $nama, $level];

                // Jika password diisi (tidak kosong), maka update password juga
                if (!empty($password)) {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $sql_update .= ", password = ?";
                    $params .= "s";
                    $values[] = $hashed_password;
                }

                $sql_update .= " WHERE id_peserta = ?";
                $params .= "i";
                $values[] = $id_peserta_update;

                $stmt_update = $conn->prepare($sql_update);

                if ($stmt_update) {
                    // Menggunakan call_user_func_array untuk bind_param dengan array dinamis
                    call_user_func_array([$stmt_update, 'bind_param'], array_merge([$params], refValues($values)));

                    if ($stmt_update->execute()) {
                        $conn->commit();
                        $_SESSION['success_message'] = "Data registrasi berhasil diperbarui!";
                        header("Location: dashboard_admin.php");
                        exit();
                    } else {
                        throw new Exception("Gagal mengupdate data registrasi: " . $stmt_update->error);
                    }
                    $stmt_update->close();
                } else {
                    throw new Exception("Terjadi kesalahan pada persiapan query update: " . $conn->error);
                }
            }
        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = $e->getMessage();
        }
    }
}

// Fungsi helper untuk bind_param (dibutuhkan karena bind_param menerima argumen by reference)
function refValues($arr) {
    if (strnatcmp(phpversion(), '5.3') >= 0) // PHP 5.3+
    {
        $refs = array();
        foreach($arr as $key => $value)
            $refs[$key] = &$arr[$key];
        return $refs;
    }
    return $arr;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Data Registrasi</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f0f2f5;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px;
            box-sizing: border-box;
        }
        .form-container {
            background-color: #ffffff;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 500px;
            text-align: center;
        }
        .form-container h2 {
            color: #00796b;
            margin-bottom: 30px;
            font-size: 28px;
            position: relative;
            padding-bottom: 10px;
        }
        .form-container h2::after {
            content: '';
            position: absolute;
            left: 50%;
            bottom: 0;
            transform: translateX(-50%);
            width: 80px;
            height: 3px;
            background-color: #00796b;
            border-radius: 2px;
        }
        .form-group {
            margin-bottom: 20px;
            text-align: left;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 600;
            font-size: 1.1em;
        }
        .form-group input[type="text"],
        .form-group input[type="password"],
        .form-group select {
            width: calc(100% - 20px); /* Adjust for padding */
            padding: 12px 10px;
            border: 1px solid #ccc;
            border-radius: 8px;
            font-size: 1em;
            box-sizing: border-box;
        }
        .form-group input::placeholder {
            color: #999;
        }
        .button-group {
            margin-top: 30px;
        }
        .submit-btn, .back-btn {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-size: 1.1em;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s ease, color 0.3s ease;
            text-decoration: none;
            display: inline-block;
            margin: 0 10px;
        }
        .submit-btn {
            background-color: #005f56;
            color: white;
        }
        .submit-btn:hover {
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
        .alert {
            padding: 10px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-size: 0.95em;
            text-align: left;
        }
        .alert.alert-danger {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .alert.alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
    </style>
</head>
<body>
    <div class="form-container">
        <h2>Edit Data Registrasi</h2>

        <?php
        if (!empty($errors)) {
            echo '<div class="alert alert-danger">';
            foreach ($errors as $error) {
                echo '<div>' . htmlspecialchars($error) . '</div>';
            }
            echo '</div>';
        }
        if (isset($_SESSION['success_message'])) {
            echo '<div class="alert alert-success">' . htmlspecialchars($_SESSION['success_message']) . '</div>';
            unset($_SESSION['success_message']);
        }
        if (isset($_SESSION['error_message'])) {
            echo '<div class="alert alert-danger">' . htmlspecialchars($_SESSION['error_message']) . '</div>';
            unset($_SESSION['error_message']);
        }
        ?>

        <?php if ($registrasiData): ?>
            <form action="edit_registrasi.php?id=<?php echo htmlspecialchars($id_peserta); ?>" method="POST">
                <input type="hidden" name="id_peserta" value="<?php echo htmlspecialchars($registrasiData['id_peserta']); ?>">

                <div class="form-group">
                    <label for="username">Username:</label>
                    <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($registrasiData['username']); ?>" placeholder="Masukkan username">
                </div>

                <div class="form-group">
                    <label for="password">Password (kosongkan jika tidak ingin diubah):</label>
                    <input type="password" id="password" name="password" placeholder="Kosongkan jika tidak ingin diubah">
                </div>
                
                <div class="form-group">
                    <label for="nama">Nama:</label>
                    <input type="text" id="nama" name="nama" value="<?php echo htmlspecialchars($registrasiData['nama']); ?>" placeholder="Masukkan nama">
                </div>

                <div class="form-group">
                    <label for="level">Level:</label>
                    <select id="level" name="level">
                        <option value="Admin" <?php echo ($registrasiData['level'] == 'Admin') ? 'selected' : ''; ?>>Admin</option>
                        <option value="Panitia" <?php echo ($registrasiData['level'] == 'Panitia') ? 'selected' : ''; ?>>Panitia</option>
                        <option value="Penerima" <?php echo ($registrasiData['level'] == 'Penerima') ? 'selected' : ''; ?>>Penerima</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="nik_warga_terkait">NIK Warga Terkait:</label>
                    <select id="nik_warga_terkait" name="nik_warga_terkait">
                        <option value="">Pilih NIK Warga (Opsional)</option>
                        <?php foreach ($wargaList as $warga): ?>
                            <option value="<?php echo htmlspecialchars($warga['NIK']); ?>"
                                <?php echo ($selectedNik == $warga['NIK']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($warga['NIK'] . ' - ' . $warga['nama']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small style="display: block; margin-top: 5px; color: #666;">Otomatis tautkan akun registrasi ini ke data warga yang sudah ada.</small>
                </div>
                
                <div class="button-group">
                    <button type="submit" class="submit-btn">Simpan Perubahan</button><br></br>
                    <a href="dashboard_admin.php" class="back-link">Kembali ke Dashboard</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>