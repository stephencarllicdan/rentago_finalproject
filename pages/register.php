<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

$errors = [];
$fullName = "";
$email = "";
$phone = "";
$address = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!requiredField($fullName)) {
        $errors[] = "Full name is required.";
    } elseif (strlen($fullName) > 100) {
        $errors[] = "Full name must not exceed 100 characters.";
    }

    if (!validateEmail($email)) {
        $errors[] = "Please enter a valid email address.";
    } elseif (strlen($email) > 100) {
        $errors[] = "Email must not exceed 100 characters.";
    }

    if (!requiredField($phone)) {
        $errors[] = "Phone number is required.";
    } elseif (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
        $errors[] = "Please enter a valid phone number.";
    }

    if (strlen($address) > 1000) {
        $errors[] = "Address is too long.";
    }

    if (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters.";
    }

    if ($password !== $confirmPassword) {
        $errors[] = "Passwords do not match.";
    }

    if (empty($errors)) {

        try {
            $checkEmail = $pdo->prepare(
                "SELECT user_id FROM users WHERE email = :email"
            );

            $checkEmail->execute(['email' => $email]);

            if ($checkEmail->fetch()) {
                $errors[] = "Email address is already registered.";
            } else {

                $hashedPassword = hashPassword($password);

                $sql = "INSERT INTO users
                    (full_name, email, password, phone, address, role)
                    VALUES
                    (:full_name, :email, :password, :phone, :address, 'customer')";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    'full_name' => $fullName,
                    'email' => $email,
                    'password' => $hashedPassword,
                    'phone' => $phone,
                    'address' => $address
                ]);

                header("Location: login.php?registered=1");
                exit();
            }

        } catch (PDOException $e) {
            error_log(
                date('[Y-m-d H:i:s] ') . $e->getMessage() . PHP_EOL,
                3,
                __DIR__ . '/../logs/error.log'
            );

            $errors[] = "Registration failed. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account | RentaGo</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --navy: #151515;
            --navy-light: #202020;
            --orange: #d9ad58;
            --orange-light: #edc879;
            --background: #101010;
            --white: #ffffff;
            --text: #f3f3f3;
            --muted: #999999;
            --border: #303030;
            --shadow: 0 10px 30px rgba(0, 0, 0, 0.45);
            --gold-gradient: linear-gradient(135deg, #edc879, #bd8d3d);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background:
                radial-gradient(circle at top, rgba(217, 173, 88, 0.14), transparent 50%),
                var(--background);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        button,
        input,
        textarea {
            font-family: inherit;
        }

        .login-box {
            width: 100%;
            max-width: 480px;
            background: var(--navy);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 36px 30px;
            box-shadow: var(--shadow);
        }

        .login-brand {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            margin-bottom: 10px;
        }

        .brand-icon {
            width: 42px;
            height: 42px;
            background: var(--gold-gradient);
            color: #17130b;
            border-radius: 11px;
            display: grid;
            place-items: center;
            font-family: 'Manrope', sans-serif;
            font-size: 23px;
            font-weight: 800;
            flex-shrink: 0;
        }

        .login-brand h1 {
            font-family: 'Manrope', sans-serif;
            font-size: 26px;
            font-weight: 800;
            letter-spacing: -0.8px;
            color: var(--white);
        }

        .login-brand h1 span {
            color: var(--orange);
        }

        .login-subtitle {
            text-align: center;
            color: var(--muted);
            font-size: 13px;
            margin-bottom: 26px;
        }

        .alert {
            padding: 13px 15px;
            border-radius: 8px;
            font-size: 12.5px;
            margin-bottom: 20px;
            line-height: 1.5;
        }

        .alert-error {
            color: #ff9292;
            background: rgba(220, 76, 76, 0.12);
            border: 1px solid rgba(220, 76, 76, 0.3);
        }

        .form-row {
            display: flex;
            gap: 12px;
        }

        .form-row .form-group {
            flex: 1;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            color: #cccccc;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 7px;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #383838;
            border-radius: 8px;
            background: var(--navy-light);
            color: var(--text);
            font-size: 13px;
            outline: none;
            transition: border 0.2s, box-shadow 0.2s;
            resize: vertical;
        }

        .form-group input::placeholder,
        .form-group textarea::placeholder {
            color: #777777;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            border-color: var(--orange);
            box-shadow: 0 0 0 3px rgba(217, 173, 88, 0.12);
        }

        .password-wrap {
            position: relative;
        }

        .password-wrap input {
            padding-right: 58px;
        }

        .toggle-pwd {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--orange-light);
            font-size: 11.5px;
            font-weight: 700;
            cursor: pointer;
        }

        .toggle-pwd:hover {
            color: var(--orange);
        }

        .btn-submit {
            width: 100%;
            padding: 12px 17px;
            border: none;
            border-radius: 8px;
            background: var(--gold-gradient);
            color: #17130b;
            font-size: 13.5px;
            font-weight: 800;
            cursor: pointer;
            transition: filter 0.2s, transform 0.15s;
            margin-top: 4px;
        }

        .btn-submit:hover {
            filter: brightness(1.08);
            transform: translateY(-1px);
        }

        .btn-submit:active {
            transform: translateY(0);
        }

        .login-footer {
            text-align: center;
            margin-top: 22px;
            font-size: 12.5px;
            color: var(--muted);
        }

        .login-footer a {
            color: var(--orange-light);
            font-weight: 700;
        }

        .login-footer a:hover {
            text-decoration: underline;
        }

        @media (max-width: 520px) {
            .form-row {
                flex-direction: column;
                gap: 0;
            }
        }
    </style>
</head>
<body>

<div class="login-box">
    <div class="login-brand">
        <div class="brand-icon">R</div>
        <h1>Renta<span>Go</span></h1>
    </div>
    <p class="login-subtitle">Create your customer account</p>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <?php foreach ($errors as $error): ?>
                <div>• <?= clean($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label for="full_name">Full Name</label>
            <input type="text" id="full_name" name="full_name"
                   placeholder="Juan Dela Cruz"
                   value="<?= clean($fullName) ?>" required maxlength="100">
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email"
                       placeholder="you@example.com"
                       value="<?= clean($email) ?>" required maxlength="100">
            </div>

            <div class="form-group">
                <label for="phone">Phone Number</label>
                <input type="text" id="phone" name="phone"
                       placeholder="0917 123 4567"
                       value="<?= clean($phone) ?>" required maxlength="20">
            </div>
        </div>

        <div class="form-group">
            <label for="address">Address</label>
            <textarea id="address" name="address" rows="2"
                      placeholder="Street, Barangay, City"><?= clean($address) ?></textarea>
        </div>

        <div class="form-group">
            <label for="password">Password</label>
            <div class="password-wrap">
                <input type="password" id="password" name="password"
                       placeholder="Minimum 8 characters" required minlength="8">
                <button type="button" class="toggle-pwd" onclick="togglePassword('password', this)">Show</button>
            </div>
        </div>

        <div class="form-group">
            <label for="confirm_password">Confirm Password</label>
            <div class="password-wrap">
                <input type="password" id="confirm_password" name="confirm_password"
                       placeholder="Re-enter your password" required minlength="8">
                <button type="button" class="toggle-pwd" onclick="togglePassword('confirm_password', this)">Show</button>
            </div>
        </div>

        <button type="submit" class="btn-submit">Create Account</button>
    </form>

    <p class="login-footer">
        Already have an account? <a href="login.php">Login here</a>
    </p>
</div>

<script>
    function togglePassword(inputId, btn) {
        const input = document.getElementById(inputId);
        if (input.type === 'password') {
            input.type = 'text';
            btn.textContent = 'Hide';
        } else {
            input.type = 'password';
            btn.textContent = 'Show';
        }
    }
</script>

</body>
</html>