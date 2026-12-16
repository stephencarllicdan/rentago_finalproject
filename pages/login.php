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

$error = "";
$email = $_COOKIE['rentago_email'] ?? '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);

    if (!validateEmail($email) || !requiredField($password)) {
        $error = "Please enter a valid email and password.";
    } else {

        try {
            $stmt = $pdo->prepare(
                "SELECT user_id, full_name, email, password, role
                 FROM users
                 WHERE email = :email
                 LIMIT 1"
            );

            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();

            if ($user && verifyPassword($password, $user['password'])) {

                session_regenerate_id(true);

                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role'];

                if ($remember) {
                    setcookie('rentago_email', $email, [
                        'expires' => time() + (86400 * 30),
                        'path' => '/rentago/',
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]);
                } else {
                    setcookie('rentago_email', '', [
                        'expires' => time() - 3600,
                        'path' => '/rentago/',
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]);
                }

                header("Location: dashboard.php");
                exit();

            } else {
                $error = "Invalid email or password.";
            }

        } catch (PDOException $e) {

            error_log(
                date('[Y-m-d H:i:s] ') . $e->getMessage() . PHP_EOL,
                3,
                __DIR__ . '/../logs/error.log'
            );

            $error = "Unable to login right now. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | RentaGo</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --navy: #151515;
            --navy-light: #101010;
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

        *, *::before, *::after {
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
        input {
            font-family: inherit;
        }

        .login-box {
            width: 100%;
            max-width: 420px;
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
            line-height: 1.4;
        }

        .alert-success {
            color: #70dba8;
            background: rgba(22, 163, 106, 0.12);
            border: 1px solid rgba(22, 163, 106, 0.3);
        }

        .alert-error {
            color: #ff9292;
            background: rgba(220, 76, 76, 0.12);
            border: 1px solid rgba(220, 76, 76, 0.3);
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

        .form-group input {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #383838;
            border-radius: 8px;
            background-color: #101010 !important;
            color: #f3f3f3 !important;
            font-size: 13px;
            outline: none;
            transition: border 0.2s, box-shadow 0.2s;
        }

        .form-group input::placeholder {
            color: #777777;
        }

        .form-group input:focus {
            border-color: var(--orange);
            background-color: #101010 !important;
            color: #f3f3f3 !important;
            box-shadow: 0 0 0 3px rgba(217, 173, 88, 0.12);
        }

        input:-webkit-autofill,
        input:-webkit-autofill:hover,
        input:-webkit-autofill:focus,
        input:-webkit-autofill:active {
            -webkit-box-shadow: 0 0 0 30px #101010 inset !important;
            -webkit-text-fill-color: #f3f3f3 !important;
            caret-color: #f3f3f3;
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

        .remember-row {
            margin-bottom: 22px;
        }

        .remember-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #cccccc;
            font-size: 12.5px;
            cursor: pointer;
            user-select: none;
        }

        .remember-label input[type="checkbox"] {
            width: 15px;
            height: 15px;
            accent-color: var(--orange);
            cursor: pointer;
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
    </style>
</head>
<body>

<div class="login-box">
    <div class="login-brand">
        <div class="brand-icon">R</div>
        <h1>Renta<span>Go</span></h1>
    </div>
    <p class="login-subtitle">Login to your account</p>

    <?php if (isset($_GET['registered'])): ?>
        <div class="alert alert-success">
            Registration successful! You can now login.
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-error">
            <?= clean($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label for="email">Email Address</label>
            <input type="email" id="email" name="email"
                   placeholder="you@example.com"
                   value="<?= clean($email) ?>" required>
        </div>

        <div class="form-group">
            <label for="password">Password</label>
            <div class="password-wrap">
                <input type="password" id="password" name="password"
                       placeholder="Enter your password" required>
                <button type="button" class="toggle-pwd" onclick="togglePassword()">Show</button>
            </div>
        </div>

        <div class="remember-row">
            <label class="remember-label">
                <input type="checkbox" name="remember"
                    <?= isset($_COOKIE['rentago_email']) ? 'checked' : '' ?>>
                Remember my email
            </label>
        </div>

        <button type="submit" class="btn-submit">Login</button>
    </form>

    <p class="login-footer">
        Don't have an account? <a href="register.php">Register here</a>
    </p>
</div>

<script>
    function togglePassword() {
        const input = document.getElementById('password');
        const btn = document.querySelector('.toggle-pwd');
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