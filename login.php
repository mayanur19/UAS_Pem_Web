<?php
session_start();
include 'db_connect.php';

$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'];
    $password = $_POST['password'];
    $level = $_POST['level'];

    if (empty($username) || empty($password) || empty($level)) {
        $message = "Harap isi semua kolom.";
    } else {

        $stmt = $conn->prepare("SELECT id_peserta, username, password, level, nama, nik FROM registrasi WHERE username = ? AND level = ?");
        $stmt->bind_param("ss", $username, $level);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows == 1) {
            $row = $result->fetch_assoc();

            // Verifikasi password hash
            if (password_verify($password, $row['password'])) {

                $_SESSION['loggedin'] = true;
                $_SESSION['username'] = $row['username'];
                $_SESSION['level'] = $row['level'];
                $_SESSION['nama'] = $row['nama'];
                $_SESSION['nik'] = $row['nik'];

                if ($row['level'] == 'admin') {
                    header("Location: dashboard_admin.php");
                } elseif ($row['level'] == 'warga') {
                    header("Location: dashboard_warga.php");
                } elseif ($row['level'] == 'panitia') {
                    header("Location: dashboard_panitia.php");
                } elseif ($row['level'] == 'berqurban') {
                    header("Location: dashboard_berqurban.php");
                }
                exit();

            } else {
                $message = "Password salah!";
            }

        } else {
            $message = "Username atau level tidak ditemukan!";
        }

        $stmt->close();
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Sistem Idul Adha</title>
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
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }

        .login-container {
            background-color: #ffffff;
            border-radius: 16px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            padding: 45px 40px 35px;
            width: 100%;
            max-width: 420px;
            text-align: center;
        }

        .login-container img {
            max-width: 120px;
            margin-bottom: 15px;
        }

        .login-container h2 {
            font-size: 22px;
            color: #00796b;
            margin-bottom: 8px;
            font-weight: 700;
        }

        .login-container p.subtitle {
            font-size: 13px;
            color: #888;
            margin-bottom: 28px;
        }

        .form-group {
            margin-bottom: 18px;
            text-align: left;
        }

        .form-group label {
            display: block;
            margin-bottom: 6px;
            color: #444;
            font-weight: 600;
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

        .form-group input[type="text"]:focus,
        .form-group input[type="password"]:focus,
        .form-group select:focus {
            border-color: #00796b;
            box-shadow: 0 0 0 3px rgba(0, 121, 107, 0.12);
            outline: none;
            background-color: #fff;
        }

        .error-message {
            background-color: #fdecea;
            color: #c62828;
            border: 1px solid #f5c6cb;
            border-radius: 8px;
            padding: 10px 14px;
            margin-bottom: 18px;
            font-size: 13px;
            font-weight: 500;
            text-align: left;
        }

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

        .divider {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 22px 0 18px;
            color: #bbb;
            font-size: 13px;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: #e0e0e0;
        }

        .register-section {
            text-align: center;
        }

        .register-section p {
            font-size: 14px;
            color: #666;
            margin-bottom: 10px;
        }

        .register-btn {
            display: inline-block;
            width: 100%;
            padding: 12px 25px;
            background-color: #ffffff;
            color: #00796b;
            border: 2px solid #00796b;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 600;
            font-family: 'Poppins', sans-serif;
            text-decoration: none;
            transition: background-color 0.3s ease, color 0.3s ease;
            cursor: pointer;
        }

        .register-btn:hover {
            background-color: #00796b;
            color: #ffffff;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <img src="sapi.jpeg" alt="Idul Adha">
        <h2>Sistem Idul Adha</h2>
        <p class="subtitle">Masuk ke akun Anda untuk melanjutkan</p>

        <?php if (!empty($message)): ?>
            <div class="error-message">⚠️ <?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <form action="login.php" method="post">
            <div class="form-group">
                <label for="username">NIK / Username:</label>
                <input type="text" id="username" name="username" placeholder="Masukkan NIK Anda" required>
            </div>
            <div class="form-group">
                <label for="password">Kata Sandi:</label>
                <input type="password" id="password" name="password" placeholder="Masukkan kata sandi" required>
            </div>
            <div class="form-group">
                <label for="level">Level Pengguna:</label>
                <select id="level" name="level" required>
                    <option value="">-- Pilih Level --</option>
                    <option value="admin">Admin</option>
                    <option value="warga">Warga</option>
                    <option value="panitia">Panitia</option>
                    <option value="berqurban">Berqurban</option>
                </select>
            </div>
            <button type="submit">Masuk</button>
        </form>

        <div class="divider">atau</div>

        <div class="register-section">
            <p>Belum punya akun?</p>
            <a href="add_registrasi.php" class="register-btn">Daftar Sekarang</a>
        </div>
    </div>
</body>
</html>
