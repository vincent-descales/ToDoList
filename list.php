<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
// Vérifie si l'utilisateur est authentifié et récupère son ID. Si l'utilisateur n'est pas connecté, il est redirigé vers la page de connexion.
$isAjaxRequest = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
	|| (isset($_POST['ajax']) && $_POST['ajax'] === '1');
$userId = todolist_current_user_id();
if ($userId === null) {
	if ($isAjaxRequest) {
		http_response_code(401);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode([
			'success' => false,
			'errors' => ['Votre session a expiré. Rechargez la page puis reconnectez-vous.'],
		], JSON_UNESCAPED_UNICODE);
		exit;
	}
	$userId = todolist_require_authentication();
}
$csrfToken = todolist_csrf_token();
$errors = [];
// Détermine la page vers laquelle rediriger après le traitement du formulaire. Si le champ 'return_to' est défini sur 'kanban.php', on redirige vers cette page, sinon on redirige vers 'list.php'.
$returnTo = ($_POST['return_to'] ?? null) === 'kanban.php' ? 'kanban.php' : 'list.php';

// Le traitement serveur reste indispensable : les attributs de validation HTML peuvent être contournés.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	// Vérifie le jeton CSRF pour protéger contre les attaques CSRF. Si le jeton est invalide ou absent, un message d'erreur est ajouté.
	$submittedToken = $_POST['csrf_token'] ?? null;
	if (!todolist_verify_csrf_token($submittedToken)) {
		$errors[] = 'Le formulaire a expiré. Veuillez réessayer.';
	}
	// Récupère l'action soumise par le formulaire et la normalise en chaîne de caractères. Si aucune action n'est soumise, la valeur par défaut est une chaîne vide.
	$submittedAction = $_POST['action'] ?? null;
	$action = is_string($submittedAction) ? $submittedAction : '';

	if ($errors === [] && $action === 'logout') {
		todolist_sign_out();
		header('Location: index.php', true, 303);
		exit;
	}

	if ($errors === [] && !in_array($action, ['add', 'set_status', 'update', 'delete'], true)) {
		$errors[] = 'Action non reconnue.';
	}

	$title = '';
	$description = null;
	$dueDate = null;
	$priority = '';
	if ($errors === [] && in_array($action, ['add', 'update'], true)) {
		$submittedTitle = $_POST['title'] ?? null;
		$title = is_string($submittedTitle) ? trim($submittedTitle) : '';

		if ($title === '' || mb_strlen($title, 'UTF-8') > 72) {
			$errors[] = 'Le titre doit contenir entre 1 et 72 caractères.';
		}

		$submittedDescription = $_POST['description'] ?? ($action === 'add' ? '' : null);
		if (!is_string($submittedDescription)) {
			$errors[] = 'La description de la tâche est invalide.';
		} else {
			$description = trim($submittedDescription);
			if (mb_strlen($description, 'UTF-8') > 10000) {
				$errors[] = 'La description ne peut pas dépasser 10 000 caractères.';
			}
			if ($description === '') {
				$description = null;
			}
		}

		$submittedDueDate = $_POST['due_date'] ?? ($action === 'add' ? '' : null);
		if (!is_string($submittedDueDate)) {
			$errors[] = 'La date limite est invalide.';
		} elseif ($submittedDueDate !== '') {
			$parsedDueDate = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $submittedDueDate) === 1
				? DateTimeImmutable::createFromFormat('!Y-m-d', $submittedDueDate)
				: false;
			if ($parsedDueDate === false || $parsedDueDate->format('Y-m-d') !== $submittedDueDate) {
				$errors[] = 'La date limite est invalide.';
			} else {
				$dueDate = $submittedDueDate;
			}
		}

		$submittedPriority = $_POST['priority'] ?? ($action === 'add' ? 'medium' : null);
		$priority = is_string($submittedPriority) ? $submittedPriority : '';
		if (!in_array($priority, ['low', 'medium', 'high'], true)) {
			$errors[] = 'La priorité sélectionnée est invalide.';
		}
	}

	$status = '';
	if ($errors === [] && $action === 'set_status') {
		$submittedStatus = $_POST['status'] ?? null;
		$status = is_string($submittedStatus) ? $submittedStatus : '';

		// Seuls les trois états prévus par le schéma sont acceptés.
		if (!in_array($status, ['todo', 'in_progress', 'done'], true)) {
			$errors[] = 'Statut de tâche invalide.';
		}
	}

	$taskId = false;
	if ($errors === [] && in_array($action, ['set_status', 'update', 'delete'], true)) {
		$submittedTaskId = $_POST['task_id'] ?? null;
		$taskId = is_string($submittedTaskId)
			? filter_var($submittedTaskId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
			: false;

		if ($taskId === false) {
			$errors[] = 'Tâche invalide.';
		}
	}
	if ($errors !== [] && $isAjaxRequest) {
		http_response_code(422);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['success' => false, 'errors' => $errors], JSON_UNESCAPED_UNICODE);
		exit;
	}
	// A partir de ce point, toutes les données sont validées et sécurisées pour l'insertion dans la base de données.
	if ($errors === []) {
		try {
			$pdo = require __DIR__ . '/db.php';

			switch ($action) {
				case 'add':
					$statement = $pdo->prepare(
						'INSERT INTO tasks (user_id, title, description, due_date, priority)
						VALUES (:user_id, :title, :description, :due_date, :priority)'
					);
					$statement->execute([
						'user_id' => $userId,
						'title' => $title,
						'description' => $description,
						'due_date' => $dueDate,
						'priority' => $priority,
					]);
					$taskId = (int) $pdo->lastInsertId();
					break;

				case 'set_status':
					// On met à jour ici le tableau des tâches. Le user_id empêche de modifier le statut d'une tâche appartenant à un autre compte.
					$statement = $pdo->prepare(
						'UPDATE tasks SET status = :status WHERE id = :id AND user_id = :user_id'
					);
					$statement->execute([
						'status' => $status,
						'id' => $taskId,
						'user_id' => $userId,
					]);
					break;

				case 'update':
					$statement = $pdo->prepare(
						'UPDATE tasks
						SET title = :title, description = :description, due_date = :due_date, priority = :priority
						WHERE id = :id AND user_id = :user_id'
					);
					$statement->execute([
						'title' => $title,
						'description' => $description,
						'due_date' => $dueDate,
						'priority' => $priority,
						'id' => $taskId,
						'user_id' => $userId,
					]);
					if ($statement->rowCount() === 0) {
						$ownershipStatement = $pdo->prepare(
							'SELECT id FROM tasks WHERE id = :id AND user_id = :user_id'
						);
						$ownershipStatement->execute([
							'id' => $taskId,
							'user_id' => $userId,
						]);
						if ($ownershipStatement->fetch() === false) {
							throw new RuntimeException('Cette tâche n’existe pas ou ne vous appartient pas.');
						}
					}
					break;

				case 'delete':
					$statement = $pdo->prepare(
						'DELETE FROM tasks WHERE id = :id AND user_id = :user_id'
					);
					$statement->execute([
						'id' => $taskId,
						'user_id' => $userId,
					]);
					break;
			}
		} catch (Throwable $exception) {
			error_log('TodoList request failed: ' . $exception->getMessage());
			if ($isAjaxRequest) {
				http_response_code(500);
				header('Content-Type: application/json; charset=utf-8');
				echo json_encode([
					'success' => false,
					'errors' => [$exception->getMessage()],
				], JSON_UNESCAPED_UNICODE);
				exit;
			}
			$errors[] = 'Une erreur est survenue lors de l’enregistrement.';
		}

		if ($errors === []) {
			if ($isAjaxRequest) {
				header('Content-Type: application/json; charset=utf-8');
				echo json_encode([
					'success' => true,
					'action' => $action,
					'task' => [
						'id' => $taskId,
						'title' => $title,
						'description' => $description,
						'due_date' => $dueDate,
						'priority' => $priority ?: 'medium',
						'status' => $status ?: 'todo',
					],
				], JSON_UNESCAPED_UNICODE);
				exit;
			}

			header('Location: ' . $returnTo, true, 303);
			exit;
		}
	}
}

if ($errors !== [] && $returnTo === 'kanban.php' && !$isAjaxRequest) {
	$_SESSION['task_errors'] = $errors;
	header('Location: kanban.php', true, 303);
	exit;
}

$pdo = require __DIR__ . '/db.php';
$statement = $pdo->prepare(
	'SELECT id, title, description, due_date, priority, status
	FROM tasks
	WHERE user_id = :user_id
	ORDER BY status ASC, created_at DESC, id DESC'
);
$statement->execute(['user_id' => $userId]);
$tasks = $statement->fetchAll();

$displayName = $_SESSION['username'] ?? 'Compte';
if (!is_string($displayName)) {
	$displayName = 'Compte';
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Mes tâches — TodoList</title>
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
			<a class="button button-primary" href="list.php" aria-current="page">Mes tâches</a>
			<a class="button button-outline" href="kanban.php">Tableau Kanban</a>
			<span class="account-status">Connecté : <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></span>
			<form action="list.php" method="post">
				<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
				<button class="button button-outline" type="submit" name="action" value="logout">Déconnexion</button>
			</form>
			<button class="theme-toggle" id="theme-toggle" type="button" aria-pressed="false">
				<span class="theme-switch" aria-hidden="true"><span class="theme-switch-knob"></span></span>
				<span id="theme-label">Light mode</span>
			</button>
		</nav>
	</header>

	<main class="tasks-main" id="taches">
		<h1>Mes tâches à faire</h1>
		<!-- Échappe le texte affiché pour qu'une valeur ne soit pas interprétée comme du HTML. -->
		<?php if ($errors !== []): ?>
			<ul class="registration-feedback registration-errors" role="alert">
				<?php foreach ($errors as $error): ?>
					<li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<section class="preview" aria-labelledby="add-task-title">
			<h2 id="add-task-title">Ajouter une tâche</h2>
			<form class="task-create-form" action="list.php" method="post">
				<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
				<input type="hidden" name="action" value="add">
				<label class="visually-hidden" for="new-task">Titre de la nouvelle tâche</label>
				<input id="new-task" name="title" type="text" maxlength="72" placeholder="Que devez-vous faire ?" required>
				<button class="button button-primary" type="submit">Ajouter</button>
			</form>
		</section>

		<section aria-labelledby="task-list-title">
			<h2 id="task-list-title">Tableau des tâches</h2>
			<?php if ($tasks === []): ?>
				<p class="hero-copy">Aucune tâche pour le moment. Ajoutez-en une ci-dessus.</p>
			<?php else: ?>
				<div class="task-sort-control">
					<label for="task-sort">Trier les tâches par</label>
					<select id="task-sort">
						<option value="status">Statut</option>
						<option value="priority">Priorité</option>
						<option value="alphabetical">Ordre alphabétique (première lettre)</option>
					</select>
					<label for="task-sort-direction">Sens du tri</label>
					<select id="task-sort-direction">
						<option value="ascending">Croissant</option>
						<option value="descending">Décroissant</option>
					</select>
				</div>
				<div class="task-list">
					<?php foreach ($tasks as $task): ?>
						<?php
						$status = $task['status'];
						$isDone = $status === 'done';
						$isInProgress = $status === 'in_progress';
						$statusSelectClass = $isDone ? 'status-done' : ($isInProgress ? 'status-in-progress' : '');
						$priorityClass = 'priority-' . $task['priority'];
						$priorityLabel = ['low' => 'Basse', 'medium' => 'Moyenne', 'high' => 'Haute'][$task['priority']];
						?>
						<article class="task-entry" data-priority="<?= htmlspecialchars($task['priority'], ENT_QUOTES, 'UTF-8') ?>" data-status="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>" data-title="<?= htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8') ?>">
							<div class="task-entry-heading">
								<form class="task-status-form" action="list.php" method="post">
									<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
									<input type="hidden" name="action" value="set_status">
									<input type="hidden" name="task_id" value="<?= (int) $task['id'] ?>">
									<label class="visually-hidden" for="task-status-<?= (int) $task['id'] ?>">Statut de la tâche</label>
									<select<?= $statusSelectClass !== '' ? ' class="' . $statusSelectClass . '"' : '' ?> id="task-status-<?= (int) $task['id'] ?>" name="status">
										<option value="todo"<?= $status === 'todo' ? ' selected' : '' ?>>À faire</option>
										<option value="in_progress"<?= $isInProgress ? ' selected' : '' ?>>En cours</option>
										<option value="done"<?= $isDone ? ' selected' : '' ?>>Terminée</option>
									</select>
								</form>
								<strong class="task-title<?= $isDone ? ' task-title-complete' : '' ?>"><?= htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8') ?></strong>
							</div>
							<ul class="task-meta">
								<?php if ($task['due_date'] !== null): ?>
									<?php $formattedDueDate = DateTimeImmutable::createFromFormat('!Y-m-d', $task['due_date']); ?>
									<li class="task-date">Échéance : <time datetime="<?= htmlspecialchars($task['due_date'], ENT_QUOTES, 'UTF-8') ?>"><?= $formattedDueDate->format('d/m/Y') ?></time></li>
								<?php endif; ?>
								<li class="task-priority">Priorité : <span class="priority-tag <?= htmlspecialchars($priorityClass, ENT_QUOTES, 'UTF-8') ?>"><?= $priorityLabel ?></span></li>
							</ul>
							<?php if ($task['description'] !== null && $task['description'] !== ''): ?>
								<div class="task-description">
									<p class="task-details task-details-collapsed"><?= nl2br(htmlspecialchars($task['description'], ENT_QUOTES, 'UTF-8')) ?></p>
									<button class="task-description-toggle" type="button" aria-expanded="false" aria-label="Afficher toute la description" hidden>
										<svg viewBox="0 0 24 24" aria-hidden="true">
											<path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										</svg>
										<span class="visually-hidden task-description-toggle-label">Afficher toute la description</span>
									</button>
								</div>
							<?php endif; ?>
							<div class="task-actions">
								<button class="button button-outline" type="button" data-open-dialog="edit-task-<?= (int) $task['id'] ?>">Modifier</button>
								<form action="list.php" method="post">
									<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
									<input type="hidden" name="action" value="delete">
									<input type="hidden" name="task_id" value="<?= (int) $task['id'] ?>">
									<button class="button button-danger" type="submit">Supprimer</button>
								</form>
							</div>
							<dialog class="task-edit-dialog" id="edit-task-<?= (int) $task['id'] ?>" aria-labelledby="edit-task-title-<?= (int) $task['id'] ?>">
								<form class="task-edit-form" action="list.php" method="post">
									<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
									<input type="hidden" name="action" value="update">
									<input type="hidden" name="task_id" value="<?= (int) $task['id'] ?>">
									<h2 id="edit-task-title-<?= (int) $task['id'] ?>">Modifier la tâche</h2>
									<div class="task-edit-field">
										<label for="task-title-<?= (int) $task['id'] ?>">Titre</label>
										<input id="task-title-<?= (int) $task['id'] ?>" name="title" type="text" maxlength="72" value="<?= htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8') ?>" required>
									</div>
									<div class="task-edit-field">
										<label for="task-details-<?= (int) $task['id'] ?>">Description détaillée</label>
										<textarea id="task-details-<?= (int) $task['id'] ?>" name="description" maxlength="10000" rows="8" aria-describedby="task-details-help-<?= (int) $task['id'] ?>"><?= htmlspecialchars($task['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
										<small id="task-details-help-<?= (int) $task['id'] ?>">Jusqu’à 10 000 caractères.</small>
									</div>
									<div class="task-edit-field">
										<label for="task-due-date-<?= (int) $task['id'] ?>">Date limite</label>
										<input id="task-due-date-<?= (int) $task['id'] ?>" name="due_date" type="date" value="<?= htmlspecialchars($task['due_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
									</div>
									<div class="task-edit-field">
										<label for="task-priority-<?= (int) $task['id'] ?>">Priorité</label>
										<select id="task-priority-<?= (int) $task['id'] ?>" name="priority">
											<option value="low"<?= $task['priority'] === 'low' ? ' selected' : '' ?>>Basse</option>
											<option value="medium"<?= $task['priority'] === 'medium' ? ' selected' : '' ?>>Moyenne</option>
											<option value="high"<?= $task['priority'] === 'high' ? ' selected' : '' ?>>Haute</option>
										</select>
									</div>
									<div class="task-edit-actions">
										<button class="button button-outline" type="button" data-close-dialog>Annuler</button>
										<button class="button button-primary" type="submit">Enregistrer</button>
									</div>
								</form>
							</dialog>
						</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
	</main>

	<footer>
		TodoList — Une petite étape après l'autre.<br>
		Créé par <a class="footer-link" href="https://github.com/vincent-descales">Vincent D</a>
	</footer>
</body>
</html>
