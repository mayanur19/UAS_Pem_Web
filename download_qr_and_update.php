<?php
session_start();
include 'db_connect.php'; // Pastikan file ini ada dan koneksi berhasil

// Periksa apakah pengguna sudah login dan levelnya 'warga'
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION['level'] !== 'warga') {
    header("Location: login.php");
    exit();
}

// Pastikan NIK diterima dari parameter GET
if (!isset($_GET['nik']) || empty($_GET['nik'])) {
    // Redirect back to dashboard or show an error
    header("Location: dashboard_warga.php?error=no_nik_provided");
    
    exit();
}

$nik_to_download = $_GET['nik'];
$user_session_nik = $_SESSION['nik'] ?? '';

// Verifikasi bahwa NIK yang diminta cocok dengan NIK pengguna yang sedang login
if ($nik_to_download !== $user_session_nik) {
    // Ini mencegah pengguna mengunduh QR code milik orang lain
    header("Location: dashboard_warga.php?error=unauthorized_download");
   
    exit();
}

// Query untuk mendapatkan path QR code dan status is_used
$stmt = $conn->prepare("SELECT d.qrcode_path, d.is_used, p.id_peserta
                        FROM peserta p
                        LEFT JOIN data d ON p.id_peserta = d.id_peserta
                        WHERE p.nik = ? AND p.level = 'warga'");
$stmt->bind_param("s", $nik_to_download);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $data = $result->fetch_assoc();
    $qrcode_path_db = $data['qrcode_path'];
    $is_used_db = $data['is_used'];
    $id_peserta = $data['id_peserta'];

    // Menyesuaikan path lengkap QR code
    // ASUMSI: Folder 'qrcodes/' berada di root web Anda
    $qr_full_path = 'qrcodes/' . basename($qrcode_path_db); 

    // Periksa apakah file QR code ada di server
    if (file_exists($qr_full_path)) {
        // Hanya update is_used jika saat ini 0
        if ($is_used_db == 0) {
            $update_stmt = $conn->prepare("UPDATE data SET is_used = 1 WHERE id_peserta = ?");
            $update_stmt->bind_param("i", $id_peserta);
            $update_stmt->execute();
            $update_stmt->close();

            // Opsional: Anda bisa menambahkan log ke file jika ingin memantau
            // error_log("QR Code for NIK: " . $nik_to_download . " downloaded and is_used updated to 1.");
        }

        // Paksa unduhan file ke browser
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream'); // Tipe umum untuk file biner
        header('Content-Disposition: attachment; filename="' . basename($qr_full_path) . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($qr_full_path)); // Ukuran file

        // Membersihkan output buffer untuk mencegah masalah dengan header
        ob_clean();
        flush();

        // Mengirimkan file ke browser
        readfile($qr_full_path);
        exit; // Penting untuk menghentikan eksekusi skrip setelah file dikirim
    } else {
        // File QR Code tidak ditemukan di server
        header("Location: dashboard_warga.php?error=qr_not_found_on_server");
       
        exit();
    }
} else {
    // Tidak ada data alokasi ditemukan untuk NIK ini
    header("Location: dashboard_warga.php?error=no_allocation_data");
       
    exit();
}

$stmt->close();
$conn->close();
?>