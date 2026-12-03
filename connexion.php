<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if (todolist_current_user_id() !== null) {
	header('Location: list.php', true, 303);
	exit;
}

$csrfToken = todolist_csrf_token();
$errors = [];
$identifier = '';
$authError = $_SESSION['auth_error'] ?? null;
unset($_SESSION['auth_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$submittedToken = $_POST['csrf_token'] ?? null;
	if (!todolist_verify_csrf_token($submittedToken)) {
		$errors[] = 'Le formulaire a expiré. Veuillez réessayer.';
	}

	$submittedIdentifier = $_POST['identifier'] ?? null;
	$identifier = is_string($submittedIdentifier) ? trim($submittedIdentifier) : '';
	$submittedPassword = $_POST['password'] ?? null;
	$password = is_string($submittedPassword) ? $submittedPassword : '';

	if ($identifier === '' || strlen($identifier) > 254 || $password === '' || strlen($password) > 72) {
		$errors[] = 'Identifiant ou mot de passe incorrect.';
	}

	if ($errors === []) {
		$pdo = require __DIR__ . '/db.php';
		$statement = $pdo->prepare(
			'SELECT id, username, password_hash
			FROM users
			WHERE username = :username OR email = :email
			LIMIT 1'
		);
		$statement->execute([
			'username' => $identifier,
			'email' => $identifier,
		]);
		$user = $statement->fetch();

		// Un message identique évite de révéler si le compte existe ou si seul le mot de passe est faux.
		if (!is_array($user) || !password_verify($password, $user['password_hash'])) {
			$errors[] = 'Identifiant ou mot de passe incorrect.';
		} else {
			todolist_sign_in((int) $user['id'], (string) $user['username']);
			header('Location: list.php', true, 303);
			exit;
		}
	}
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Connexion — TodoList</title>
	<link rel="stylesheet" href="style.css">
	<script src="script.js" defer></script>
</head>
<body>
	<header class="topbar" id="top_bar">
		<a class="brand" href="index.php#top_bar">
			<svg class="brand-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
				<path d="M5 4h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="2"/>
				<path d="m7 12 3 3 7-7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
			</svg>
			ToDoList
		</a>
		<nav class="navigation" aria-label="Navigation principale">
			<a class="button button-outline" href="index.php#apropos">À propos</a>
			<a class="button button-outline" href="inscription.php">Inscription</a>
			<a class="button button-primary" href="#connexion" aria-current="page">Connexion</a>
			<button class="theme-toggle" id="theme-toggle" type="button" aria-pressed="false">
				<span class="theme-switch" aria-hidden="true"><span class="theme-switch-knob"></span></span>
				<span id="theme-label">Light mode</span>
			</button>
		</nav>
	</header>

	<main class="registration-main" id="connexion">
		<section class="registration-card preview" aria-labelledby="login-title">
			<p class="eyebrow">Bon retour</p>
			<h1 id="login-title">Connexion</h1>
			<p class="hero-copy">Connectez-vous pour retrouver vos tâches.</p>

			<?php if (is_string($authError)): ?>
				<p class="registration-feedback registration-errors" role="alert"><?= htmlspecialchars($authError, ENT_QUOTES, 'UTF-8') ?></p>
			<?php endif; ?>
			<?php if ($errors !== []): ?>
				<ul class="registration-feedback registration-errors" role="alert">
					<?php foreach ($errors as $error): ?>
						<li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<form class="registration-form" action="" method="post">
				<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
				<div class="registration-field">
					<label for="identifier">Nom d’utilisateur ou e-mail</label>
					<input id="identifier" name="identifier" type="text" autocomplete="username" maxlength="254" value="<?= htmlspecialchars($identifier, ENT_QUOTES, 'UTF-8') ?>" required>
				</div>
				<div class="registration-field">
					<label for="password">Mot de passe</label>
					<input id="password" name="password" type="password" autocomplete="current-password" required>
				</div>
				<button class="button button-primary registration-submit" type="submit">Se connecter</button>
			</form>
		</section>
	</main>

	<footer>
		TodoList — Une petite étape après l'autre.<br>
		Créé par <a class="footer-link" href="https://github.com/vincent-descales">Vincent D</a>
	</footer>
</body>
</html>
