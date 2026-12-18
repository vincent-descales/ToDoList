<?php
// Ce fichier gère la page d'accueil du site.
// declare(strict_types=1); fait partie de la directive de typage strict, qui force PHP à respecter les types de données déclarés dans le code. Cela permet de détecter plus facilement les erreurs de type et d'améliorer la robustesse du code.
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$isAuthenticated = todolist_current_user_id() !== null;
$displayName = $_SESSION['username'] ?? 'Compte';
if (!is_string($displayName)) {
	$displayName = 'Compte';
}

$csrfToken = $isAuthenticated ? todolist_csrf_token() : null;

?>
<!DOCTYPE html>
<html lang="fr">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>TodoList — Organisez vos journées</title>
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
			<?php if ($isAuthenticated): ?>
				<a class="button button-outline" href="list.php">Mes tâches</a>
				<a class="button button-outline" href="kanban.php">Tableau Kanban</a>
				<span class="account-status">Connecté : <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></span>
				<form action="list.php" method="post">
					<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
					<button class="button button-outline" type="submit" name="action" value="logout">Déconnexion</button>
				</form>
			<?php else: ?>
				<a class="button button-outline" href="inscription.php">Inscription</a>
				<a class="button button-primary" href="connexion.php">Connexion</a>
			<?php endif; ?>
			<button class="theme-toggle" id="theme-toggle" type="button" aria-pressed="false">
				<span class="theme-switch" aria-hidden="true"><span class="theme-switch-knob"></span></span>
				<span id="theme-label">Light mode</span>
			</button>
		</nav>
	</header>

	<main id="accueil">
		<section class="hero" aria-labelledby="hero-title">
			<div>
				<p class="eyebrow">Simple, clair, efficace</p>
				<h1>Vos idées méritent une <em>place.</em></h1>
				<p class="hero-copy">ToDoList vous aide à organiser vos journées sans vous compliquer la vie. Notez vos tâches, gardez le cap et savourez chaque étape accomplie.</p>
				<div class="hero-actions">
					<a class="button button-primary" href="inscription.php">Commencer gratuitement</a>
					<a class="button button-outline" href="#apropos">Découvrir</a>
				</div>
			</div>

			<div class="preview" aria-label="Exemple de liste de tâches">
				<div class="preview-heading">
					<strong>Ma journée</strong>
					<span>3 tâches</span>
				</div>
				<label class="task">
					<input type="checkbox" checked>
					Préparer le café
				</label>
				<label class="task">
					<input type="checkbox">
					Terminer le dossier
					<span class="task-date">Aujourd'hui</span>
				</label>
				<label class="task">
					<input type="checkbox">
					Faire une pause
					<span class="task-date">Cet après-midi</span>
				</label>
			</div>
		</section>

		<section class="features" id="apropos" aria-labelledby="features-title">
			<div class="features-inner">
				<div class="section-heading">
					<h2 id="features-title">Une organisation qui vous ressemble</h2>
					<p>Concentrez-vous sur l'essentiel et avancez à votre rythme.</p>
				</div>
				<div class="feature-grid">
					<article class="feature-card">
						<h3>Notez vos tâches</h3>
						<p>Ajoutez facilement tout ce que vous souhaitez garder en tête.</p>
					</article>
					<article class="feature-card">
						<h3>Suivez vos progrès</h3>
						<p>Cochez les tâches terminées et voyez le chemin parcouru.</p>
					</article>
					<article class="feature-card">
						<h3>Gardez l'esprit léger</h3>
						<p>Retrouvez votre liste simplement, au même endroit.</p>
					</article>
				</div>
			</div>
		</section>
	</main>

	<footer>
		TodoList — Une petite étape après l'autre.<br>
		Créé par <a class="footer-link" href="https://github.com/vincent-descales">Vincent D</a>
	</footer>
</body>
</html>
