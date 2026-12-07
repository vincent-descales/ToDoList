<?php
// Ce fichier gère l'authentification des utilisateurs et la protection contre les attaques CSRF (Cross-Site Request Forgery). Il fournit des fonctions pour générer et vérifier les jetons CSRF, gérer les sessions utilisateur, vérifier l'authentification et déconnecter les utilisateurs.

declare(strict_types=1);
// Démarre une session si elle n'est pas déjà active, ce qui est nécessaire pour stocker les informations d'authentification et les jetons CSRF.
if (session_status() !== PHP_SESSION_ACTIVE) {
	session_start();
}

function todolist_csrf_token(): string
{
	if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
		// Génère un nouveau jeton CSRF sécurisé si aucun jeton n'existe dans la session ou si le jeton existant n'est pas une chaîne de caractères.
		$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
	}

	return $_SESSION['csrf_token'];
}

function todolist_verify_csrf_token(mixed $submittedToken): bool
{
	return is_string($submittedToken) && hash_equals(todolist_csrf_token(), $submittedToken);
}

function todolist_current_user_id(): ?int
{	
	// Récupère l'ID de l'utilisateur actuellement connecté à partir de la session. Si l'utilisateur n'est pas connecté, retourne null.
	$userId = $_SESSION['user_id'] ?? null;

	return is_int($userId) && $userId > 0 ? $userId : null;
}

function todolist_sign_in(int $userId, string $username): void
{
	session_regenerate_id(true);
	$_SESSION['user_id'] = $userId;
	$_SESSION['username'] = $username;
}

function todolist_require_authentication(): int
{
	$userId = todolist_current_user_id();
	if ($userId === null) {
		$_SESSION['auth_error'] = 'Cette page est réservée aux utilisateurs connectés. Connectez-vous ou créez un comptepour continuer.';
		header('Location: connexion.php', true, 303);
		exit;
	}

	return $userId;
}

function todolist_sign_out(): void
{
	$_SESSION = [];

	if (ini_get('session.use_cookies')) {
		$cookieParams = session_get_cookie_params();
		setcookie(session_name(), '', [
			'expires' => time() - 42000,
			'path' => $cookieParams['path'],
			'domain' => $cookieParams['domain'],
			'secure' => $cookieParams['secure'],
			'httponly' => $cookieParams['httponly'],
			'samesite' => $cookieParams['samesite'] ?? 'Lax',
		]);
	}

	session_destroy();
}
