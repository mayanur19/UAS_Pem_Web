<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $id_pembagian = $_GET['id'];

    // 1. Ambil path QR Code sebelum menghapus record
    $qrcode_path = '';
    $stmt_qr = $conn->prepare("SELECT qrcode_path FROM data WHERE id_pembagian = ?");
    $stmt_qr->bind_param("i", $id_pembagian);
    $stmt_qr->execute();
    $result_qr = $stmt_qr->get_result();
    if ($result_qr->num_rows > 0) {
        $qrcode_path = $result_qr->fetch_assoc()['qrcode_path'];
    }
    $stmt_qr->close();

    // 2. Hapus record dari database
    $stmt_delete = $conn->prepare("DELETE FROM data WHERE id_pembagian = ?");
    $stmt_delete->bind_param("i", $id_pembagian);

    if ($stmt_delete->execute()) {
        // 3. Hapus file QR Code jika ada
        if (!empty($qrcode_path) && file_exists($qrcode_path)) {
            unlink($qrcode_path); // Hapus file
        }
        $_SESSION['message'] = "Data pembagian daging berhasil dihapus!";
        $_SESSION['message_type'] = "success";
    } else {
        $_SESSION['message'] = "Error menghapus data pembagian daging: " . $stmt_delete->error;
        $_SESSION['message_type'] = "error";
    }
    $stmt_delete->close();
} else {
    $_SESSION['message'] = "ID Pembagian tidak valid atau tidak diberikan.";
    $_SESSION['message_type'] = "error";
}

$conn->close();
header("Location: dashboard_admin.php"); // Redirect kembali ke dashboard
exit();
?>