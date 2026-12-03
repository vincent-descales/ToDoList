<?php
// Ce fichier configure la connexion à la base de données en utilisant PDO (PHP Data Objects) pour interagir avec une base de données MySQL. Il récupère les informations de connexion à partir des variables d'environnement et crée une instance PDO avec les options appropriées pour la gestion des erreurs et le mode de récupération des résultats.

declare(strict_types=1);

$dbHost = getenv('TODOLIST_DB_HOST') ?: 'localhost';
$dbName = getenv('TODOLIST_DB_NAME') ?: 'todolist';
$dbUsername = getenv('TODOLIST_DB_USER') ?: 'admin';
// Le mot de passe reste dans l'environnement plutôt que dans le code source.
$dbPassword = getenv('TODOLIST_DB_PASSWORD');

if ($dbPassword === false) {
	throw new RuntimeException(
		'Configurez la variable d’environnement TODOLIST_DB_PASSWORD avant de vous connecter.'
	);
}
// Crée une chaîne de connexion DSN pour PDO en utilisant le nom d'hôte, le nom de la base de données et le jeu de caractères UTF-8.
$dbDsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbName);

// Crée et retourne une instance PDO pour se connecter à la base de données MySQL avec les options appropriées pour la gestion des erreurs et le mode de récupération des résultats.
return new PDO($dbDsn, $dbUsername, $dbPassword, [
	PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
	PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
	PDO::ATTR_EMULATE_PREPARES => false,
]);
