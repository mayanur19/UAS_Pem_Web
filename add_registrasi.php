<?php
session_start();
include 'db_connect.php';

// Halaman ini bisa diakses dari login (publik) ATAU dari admin dashboard
// Jika sudah login sebagai admin, tampilkan tombol "Kembali ke Dashboard"
$is_admin = isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true && isset($_SESSION['level']) && $_SESSION['level'] === 'admin';

$message = '';
$warga_list = [];

// Ambil daftar NIK dan Nama dari tabel 'warga' untuk suggestion
$res_warga = $conn->query("SELECT nik, nama FROM warga ORDER BY nama ASC");
if ($res_warga) {
    while ($row = $res_warga->fetch_assoc()) {
        $warga_list[] = $row;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $level = $_POST['level'] ?? '';
    $nik = trim($_POST['nik'] ?? '') ?: null;
    $nama = trim($_POST['nama'] ?? '');

    // Level yang diizinkan (admin tidak bisa daftar sendiri)
    $allowed_levels = ['warga', 'panitia', 'berqurban'];

    if (empty($username) || empty($password) || empty($confirm_password) || empty($level) || empty($nama)) {
        $message = ['type' => 'error', 'text' => 'Semua kolom wajib diisi!'];
    } elseif ($password !== $confirm_password) {
        $message = ['type' => 'error', 'text' => 'Konfirmasi password tidak cocok!'];
    } elseif (strlen($password) < 6) {
        $message = ['type' => 'error', 'text' => 'Password minimal 6 karakter!'];
    } elseif (!in_array($level, $allowed_levels)) {
        $message = ['type' => 'error', 'text' => 'Level yang dipilih tidak valid.'];
    } else {
        // Cek apakah username sudah digunakan
        $check_stmt = $conn->prepare("SELECT id_peserta FROM registrasi WHERE username = ?");
        $check_stmt->bind_param("s", $username);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();

        if ($check_result->num_rows > 0) {
            $message = ['type' => 'error', 'text' => 'Username sudah digunakan, silakan pilih username lain.'];
        } else {
            // ✅ ENKRIPSI PASSWORD dengan password_hash (bcrypt)
            $hashed_password = password_hash($password, PASSWORD_BCRYPT);

            $stmt = $conn->prepare("INSERT INTO registrasi (username, password, level, nik, nama) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $username, $hashed_password, $level, $nik, $nama);

            if ($stmt->execute()) {
                $message = ['type' => 'success', 'text' => 'Registrasi berhasil! Silakan login dengan akun Anda.'];
            } else {
                $message = ['type' => 'error', 'text' => 'Terjadi kesalahan: ' . htmlspecialchars($stmt->error)];
            }
            $stmt->close();
        }
        $check_stmt->close();
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrasi Akun - Sistem Idul Adha</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #e8f5e9 0%, #f0f2f5 100%);
            min-height: 100vh;
            padding: 30px 20px;
            display: flex;
            justify-content: center;
            align-items: flex-start;
        }

        .container {
            max-width: 520px;
            width: 100%;
            background-color: #ffffff;
            border-radius: 16px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            padding: 40px 35px 30px;
            margin-top: 20px;
        }

        .header-area {
            text-align: center;
            margin-bottom: 30px;
        }

        .header-area h2 {
            color: #00796b;
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .header-area p {
            color: #888;
            font-size: 13px;
        }

        .message {
            padding: 12px 16px;
            margin-bottom: 22px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            display: flex;
            align-items: flex-start;
            gap: 8px;
        }

        .message.success {
            background-color: #e8f5e9;
            color: #2e7d32;
            border: 1px solid #a5d6a7;
        }

        .message.error {
            background-color: #fdecea;
            color: #c62828;
            border: 1px solid #f5c6cb;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
            color: #444;
            font-size: 14px;
        }

        .form-group input[type="text"],
        .form-group input[type="password"],
        .form-group select {
            width: 100%;
            padding: 11px 14px;
            border: 1.5px solid #ddd;
            border-radius: 8px;
            font-size: 15px;
            font-family: 'Poppins', sans-serif;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
            background-color: #fafafa;
        }

        .form-group input:focus,
        .form-group select:focus {
            border-color: #00796b;
            box-shadow: 0 0 0 3px rgba(0, 121, 107, 0.12);
            outline: none;
            background-color: #fff;
        }

        .form-group small {
            color: #999;
            font-size: 12px;
            display: block;
            margin-top: 5px;
        }

        .password-hint {
            font-size: 12px;
            color: #999;
            margin-top: 5px;
        }

        /* Password kekuatan indikator */
        .password-strength {
            height: 4px;
            border-radius: 4px;
            margin-top: 6px;
            transition: all 0.3s ease;
            background: #eee;
        }

        .strength-weak   { background: #e53935; width: 33%; }
        .strength-medium { background: #fb8c00; width: 66%; }
        .strength-strong { background: #43a047; width: 100%; }

        .strength-label {
            font-size: 11px;
            margin-top: 3px;
        }
        .strength-label.weak   { color: #e53935; }
        .strength-label.medium { color: #fb8c00; }
        .strength-label.strong { color: #43a047; }

        button[type="submit"] {
            background-color: #00796b;
            color: white;
            padding: 13px 25px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            font-family: 'Poppins', sans-serif;
            cursor: pointer;
            transition: background-color 0.3s ease, transform 0.1s ease;
            width: 100%;
            margin-top: 8px;
        }

        button[type="submit"]:hover {
            background-color: #005f56;
        }

        button[type="submit"]:active {
            transform: scale(0.98);
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 18px;
            color: #00796b;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        .lock-icon {
            display: inline-block;
            background: #e8f5e9;
            color: #00796b;
            border-radius: 50%;
            width: 54px;
            height: 54px;
            line-height: 54px;
            font-size: 24px;
            margin-bottom: 12px;
        }

        .security-note {
            background: #e8f5e9;
            border-left: 3px solid #00796b;
            border-radius: 6px;
            padding: 10px 14px;
            font-size: 12px;
            color: #555;
            margin-bottom: 20px;
        }

        .security-note strong {
            color: #00796b;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header-area">
            <div class="lock-icon">🔐</div>
            <h2>Daftar Akun Baru</h2>
            <p>Buat akun untuk mengakses Sistem Idul Adha</p>
        </div>

        <?php if (!empty($message)): ?>
            <div class="message <?php echo $message['type']; ?>">
                <?php echo $message['type'] === 'success' ? '✅' : '⚠️'; ?>
                <?php echo htmlspecialchars($message['text']); ?>
            </div>
            <?php if ($message['type'] === 'success'): ?>
                <a href="login.php" style="display:block; text-align:center; margin-bottom:20px;">
                    <button type="button" style="background:#00796b; color:#fff; border:none; padding:12px 25px; border-radius:8px; font-size:15px; font-weight:600; cursor:pointer; width:100%; font-family:Poppins,sans-serif;">
                        Pergi ke Halaman Login
                    </button>
                </a>
            <?php endif; ?>
        <?php endif; ?>

        <div class="security-note">
            <strong>🔒 Keamanan Data:</strong> Password Anda akan dienkripsi secara otomatis sebelum disimpan ke database.
        </div>

        <form action="add_registrasi.php" method="POST">
            <div class="form-group">
                <label for="username">Username:</label>
                <input type="text" id="username" name="username"
                       value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>"
                       placeholder="Masukkan username unik Anda" required>
            </div>

            <div class="form-group">
                <label for="nik">NIK:</label>
                <input type="text" id="nik" name="nik"
                       value="<?php echo isset($_POST['nik']) ? htmlspecialchars($_POST['nik']) : ''; ?>"
                       list="warga_nik_list" placeholder="Ketik NIK atau pilih dari daftar (opsional)">
                <datalist id="warga_nik_list">
                    <?php foreach ($warga_list as $warga): ?>
                        <option value="<?php echo htmlspecialchars($warga['nik']); ?>">
                            <?php echo htmlspecialchars($warga['nama']); ?>
                        </option>
                    <?php endforeach; ?>
                </datalist>
                <small>Jika NIK tidak terdaftar, masukkan secara manual atau kosongkan.</small>
            </div>

            <div class="form-group">
                <label for="nama">Nama Lengkap:</label>
                <input type="text" id="nama" name="nama"
                       value="<?php echo isset($_POST['nama']) ? htmlspecialchars($_POST['nama']) : ''; ?>"
                       placeholder="Masukkan nama lengkap Anda" required>
            </div>

            <div class="form-group">
                <label for="level">Level Pengguna:</label>
                <select id="level" name="level" required>
                    <option value="">-- Pilih Level --</option>
                    <option value="warga" <?php echo (isset($_POST['level']) && $_POST['level'] == 'warga') ? 'selected' : ''; ?>>Warga</option>
                    <option value="panitia" <?php echo (isset($_POST['level']) && $_POST['level'] == 'panitia') ? 'selected' : ''; ?>>Panitia</option>
                    <option value="berqurban" <?php echo (isset($_POST['level']) && $_POST['level'] == 'berqurban') ? 'selected' : ''; ?>>Berqurban</option>
                </select>
            </div>

            <div class="form-group">
                <label for="password">Password:</label>
                <input type="password" id="password" name="password"
                       placeholder="Minimal 6 karakter" required oninput="checkStrength(this.value)">
                <div class="password-strength" id="strengthBar"></div>
                <div class="strength-label" id="strengthLabel"></div>
            </div>

            <div class="form-group">
                <label for="confirm_password">Konfirmasi Password:</label>
                <input type="password" id="confirm_password" name="confirm_password"
                       placeholder="Ulangi password Anda" required>
            </div>

            <button type="submit">Daftar Sekarang</button>
        </form>

        <?php if ($is_admin): ?>
            <a href="dashboard_admin.php" class="back-link">← Kembali ke Dashboard Admin</a>
        <?php else: ?>
            <a href="login.php" class="back-link">← Sudah punya akun? Masuk di sini</a>
        <?php endif; ?>
    </div>

    <script>
        // Auto-fill nama berdasarkan NIK yang dipilih
        document.addEventListener('DOMContentLoaded', function () {
            const nikInput = document.getElementById('nik');
            const namaInput = document.getElementById('nama');
            const wargaDatalist = document.getElementById('warga_nik_list');

            nikInput.addEventListener('input', function () {
                const enteredNik = nikInput.value;
                for (let i = 0; i < wargaDatalist.options.length; i++) {
                    if (wargaDatalist.options[i].value === enteredNik) {
                        namaInput.value = wargaDatalist.options[i].textContent.trim();
                        break;
                    }
                }
            });

            // Validasi konfirmasi password real-time
            const confirmInput = document.getElementById('confirm_password');
            confirmInput.addEventListener('input', function () {
                const pw = document.getElementById('password').value;
                if (this.value && this.value !== pw) {
                    this.style.borderColor = '#e53935';
                } else {
                    this.style.borderColor = '';
                }
            });
        });

        // Indikator kekuatan password
        function checkStrength(password) {
            const bar = document.getElementById('strengthBar');
            const label = document.getElementById('strengthLabel');
            bar.className = 'password-strength';
            label.className = 'strength-label';

            if (!password) {
                bar.style.width = '0';
                label.textContent = '';
                return;
            }

            const hasUpper = /[A-Z]/.test(password);
            const hasNumber = /[0-9]/.test(password);
            const hasSpecial = /[^A-Za-z0-9]/.test(password);
            const isLong = password.length >= 8;

            const score = [hasUpper, hasNumber, hasSpecial, isLong].filter(Boolean).length;

            if (score <= 1) {
                bar.classList.add('strength-weak');
                label.classList.add('weak');
                label.textContent = 'Kekuatan: Lemah';
            } else if (score <= 2) {
                bar.classList.add('strength-medium');
                label.classList.add('medium');
                label.textContent = 'Kekuatan: Sedang';
            } else {
                bar.classList.add('strength-strong');
                label.classList.add('strong');
                label.textContent = 'Kekuatan: Kuat';
            }
        }
    </script>
</body>
</html>
