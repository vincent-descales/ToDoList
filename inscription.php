<?php

declare(strict_types=1);
// Ce fichier gère l'inscription des utilisateurs à l'application TodoList. Il inclut la logique pour valider les entrées, créer un compte utilisateur et gérer les erreurs. 
// DIR est une constante magique qui représente le répertoire du fichier actuel.
require_once __DIR__ . '/auth.php';

if (todolist_current_user_id() !== null) {
	header('Location: list.php', true, 303);
	exit;
}
// Génère un jeton CSRF unique pour le formulaire d'inscription afin de protéger contre les attaques CSRF.
$csrfToken = todolist_csrf_token();
$errors = [];
$username = '';
$email = '';

// Le traitement serveur reste indispensable : les attributs de validation HTML peuvent être contournés.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$submittedToken = $_POST['csrf_token'] ?? null;
	// hash_equals compare les jetons sans révéler progressivement leur contenu.
	if (!todolist_verify_csrf_token($submittedToken)) {
		$errors[] = 'Le formulaire a expiré. Veuillez réessayer.';
	}

	// Le contrôle de type évite d'accepter un tableau envoyé à la place du texte attendu.
	$submittedUsername = $_POST['username'] ?? null;
	$username = is_string($submittedUsername) ? trim($submittedUsername) : '';
	// La règle doit correspondre aux caractères autorisés et aux limites de la colonne SQL.
	if (!preg_match('/\A[a-zA-Z0-9_]{3,30}\z/', $username)) {
		$errors[] = 'Le nom d’utilisateur doit contenir de 3 à 30 lettres, chiffres ou tirets bas.';
	}

	$submittedEmail = $_POST['email'] ?? null;
	$email = is_string($submittedEmail) ? trim($submittedEmail) : '';
	// Vérifie le format et la longueur maximale acceptée par la colonne email.
	if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
		$errors[] = 'Veuillez saisir une adresse e-mail valide.';
	}

	$submittedPassword = $_POST['password'] ?? null;
	$password = is_string($submittedPassword) ? $submittedPassword : '';
	// Vérifie une longueur minimale et évite la limite de troncature de bcrypt (72 octets).
	if (mb_strlen($password, 'UTF-8') < 8) {
		$errors[] = 'Le mot de passe doit contenir au moins 8 caractères.';
	} elseif (strlen($password) > 72) {
		$errors[] = 'Le mot de passe ne peut pas dépasser 72 octets.';
	}

	// Aucune connexion ni insertion n'est tentée tant qu'une validation a échoué.
	if ($errors === []) {
		$passwordHash = password_hash($password, PASSWORD_DEFAULT);
		if ($passwordHash === false) {
			throw new RuntimeException('Le hachage du mot de passe a échoué.');
		}
        // Crée une connexion PDO pour interagir avec la base de données.
		$pdo = require __DIR__ . '/db.php';
		// Les paramètres séparés empêchent les valeurs fournies par l'utilisateur d'altérer la requête SQL.
		$statement = $pdo->prepare(
			'INSERT INTO users (username, email, password_hash) VALUES (:username, :email, :password_hash)'
		);

		try {
			$statement->execute([
				'username' => $username,
				'email' => $email,
				'password_hash' => $passwordHash,
			]);
		} catch (PDOException $exception) {
			// Le code MySQL 1062 désigne un doublon sur les contraintes UNIQUE; les autres erreurs remontent.
			$isDuplicate = $exception->getCode() === '23000'
				&& (int) ($exception->errorInfo[1] ?? 0) === 1062;

			if (!$isDuplicate) {
				throw $exception;
			}

			$errors[] = 'Ce nom d’utilisateur ou cette adresse e-mail est déjà utilisé.';
		}

		if ($errors === []) {
			$userId = (int) $pdo->lastInsertId();
			if ($userId < 1) {
				throw new RuntimeException('Impossible de récupérer l’identifiant du compte créé.');
			}

			// Ouvre une session authentifiée juste après l'inscription et protège-la contre la fixation de session.
			todolist_sign_in($userId, $username);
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
	<title>Inscription — TodoList</title>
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
			<a class="button button-outline" href="#inscription" aria-current="page">Inscription</a>
			<a class="button button-primary" href="connexion.php">Connexion</a>
			<button class="theme-toggle" id="theme-toggle" type="button" aria-pressed="false">
				<span class="theme-switch" aria-hidden="true"><span class="theme-switch-knob"></span></span>
				<span id="theme-label">Light mode</span>
			</button>
		</nav>
	</header>

	<main class="registration-main" id="inscription">
		<section class="registration-card preview" aria-labelledby="registration-title">
			<p class="eyebrow">Rejoignez TodoList</p>
			<h1 id="registration-title">Créer un compte</h1>
			<p class="hero-copy">Inscrivez-vous pour organiser vos journées simplement.</p>

			<!-- Échappe le texte affiché pour qu'une valeur ne soit pas interprétée comme du HTML. -->
			<?php if ($errors !== []): ?>
				<ul class="registration-feedback registration-errors" role="alert">
					<?php foreach ($errors as $error): ?>
						<li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<form class="registration-form" action="" method="post">
				<!-- Le serveur compare ce jeton à celui stocké dans la session. -->
				<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
				<div class="registration-field">
					<label for="username">Nom d'utilisateur</label>
					<!-- Ces contraintes améliorent l'expérience, mais le PHP les revalide côté serveur. -->
					<input id="username" name="username" type="text" autocomplete="username" minlength="3" maxlength="30" pattern="[a-zA-Z0-9_]{3,30}" value="<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?>" required>
				</div>
				<div class="registration-field">
					<label for="email">Adresse e-mail</label>
					<input id="email" name="email" type="email" autocomplete="email" maxlength="254" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" required>
				</div>
				<div class="registration-field">
					<label for="password">Mot de passe</label>
					<input id="password" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
					<small>8 caractères minimum (72 maximum).</small>
				</div>
				<button class="button button-primary registration-submit" type="submit">Créer mon compte</button>
			</form>
		</section>
	</main>

	<footer>
		TodoList — Une petite étape après l'autre.<br>
		Créé par <a class="footer-link" href="https://github.com/vincent-descales">Vincent D</a>
	</footer>
</body>
</html>