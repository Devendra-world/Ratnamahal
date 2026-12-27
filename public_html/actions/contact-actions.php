<?php
require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();
requireValidCsrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = trim((string) ($_POST['name'] ?? ''));
    $email   = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone   = trim((string) ($_POST['phone'] ?? ''));
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));

    if ($name !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && $message !== '') {
        $stmt = getDB()->prepare(
            'INSERT INTO contact_messages (message_type, name, email, phone, subject, message, status)
             VALUES ("enquiry", ?, ?, ?, ?, ?, "unread")'
        );
        $stmt->execute([$name, $email, $phone, $subject, $message]);
        setFlash('success', 'Your enquiry has been received. Our RATNAMAHAL jewellery team will get back to you.');
    } else {
        setFlash('error', 'Please complete all required enquiry fields.');
    }
}
header('Location: ../contact.php');
exit;
