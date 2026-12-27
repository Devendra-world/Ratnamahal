<?php
require_once __DIR__ . '/../includes/functions.php';
requireValidCsrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $stmt = getDB()->prepare(
            'INSERT INTO contact_messages (message_type, email, subject, status) VALUES ("newsletter", ?, "Catalogue Subscription", "unread")'
        );
        $stmt->execute([$email]);
        setFlash('success', 'Thank you! Your email has been registered in our private atelier list.');
    } else {
        setFlash('error', 'Please enter a valid email address.');
    }
}
header('Location: ../index.php');
exit;
