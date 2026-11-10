<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = isset($_POST['email']) ? $_POST['email'] : '';
    $message = isset($_POST['message']) ? $_POST['message'] : '';

    mail('admin@example.com', 'Contact from '.$email, $message);
    echo 'Sent';
    return;
}
?>
<form method="post">
    <input type="hidden" name="_token" value="<?= md5(uniqid('', true)) ?>">
    <input name="email"><textarea name="message"></textarea>
</form>
