<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$userId = todolist_current_user_id();
$isAjaxRequest = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
	|| (isset($_POST['ajax']) && $_POST['ajax'] === '1');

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
$errors = is_array($_SESSION['task_errors'] ?? null) ? $_SESSION['task_errors'] : [];
unset($_SESSION['task_errors']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$submittedToken = $_POST['csrf_token'] ?? null;
	if (!todolist_verify_csrf_token($submittedToken)) {
		$errors[] = 'Le formulaire a expiré. Veuillez réessayer.';
	}

	$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
	if ($action === 'logout') {
		if ($errors === []) {
			todolist_sign_out();
			header('Location: index.php', true, 303);
			exit;
		}
	} elseif ($action === 'set_status') {
		$status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
		$taskId = filter_var($_POST['task_id'] ?? null, FILTER_VALIDATE_INT, [
			'options' => ['min_range' => 1],
		]);

		if (!in_array($status, ['todo', 'in_progress', 'done'], true)) {
			$errors[] = 'Statut de tâche invalide.';
		}
		if ($taskId === false) {
			$errors[] = 'Tâche invalide.';
		}

		if ($errors === []) {
			try {
				$pdo = require __DIR__ . '/db.php';
				$statement = $pdo->prepare(
					'UPDATE tasks SET status = :status WHERE id = :id AND user_id = :user_id'
				);
				$statement->execute([
					'status' => $status,
					'id' => $taskId,
					'user_id' => $userId,
				]);

				if ($isAjaxRequest) {
					header('Content-Type: application/json; charset=utf-8');
					echo json_encode([
						'success' => true,
						'task_id' => $taskId,
						'status' => $status,
					], JSON_UNESCAPED_UNICODE);
					exit;
				}

				header('Location: kanban.php', true, 303);
				exit;
			} catch (Throwable $exception) {
				error_log('TodoList Kanban request failed: ' . $exception->getMessage());
				$errors[] = 'Impossible de modifier le statut de cette tâche.';
			}
		}
	} else {
		$errors[] = 'Action non reconnue.';
	}

	if ($isAjaxRequest) {
		http_response_code(422);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode([
			'success' => false,
			'errors' => $errors,
		], JSON_UNESCAPED_UNICODE);
		exit;
	}
}

$pdo = require __DIR__ . '/db.php';
$statement = $pdo->prepare(
	'SELECT id, title, description, due_date, priority, status
	FROM tasks
	WHERE user_id = :user_id
	ORDER BY created_at DESC, id DESC'
);
$statement->execute(['user_id' => $userId]);
$tasks = $statement->fetchAll();

$displayName = $_SESSION['username'] ?? 'Compte';
if (!is_string($displayName)) {
	$displayName = 'Compte';
}

$columns = [
	'todo' => 'À faire',
	'in_progress' => 'En cours',
	'done' => 'Terminées',
];
$priorityLabels = [
	'low' => 'Basse',
	'medium' => 'Moyenne',
	'high' => 'Haute',
];

$tasksByStatus = [
	'todo' => [],
	'in_progress' => [],
	'done' => [],
];
foreach ($tasks as $task) {
	$status = $task['status'];
	if (isset($tasksByStatus[$status])) {
		$tasksByStatus[$status][] = $task;
	}
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Tableau Kanban — TodoList</title>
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
			<a class="button button-outline" href="list.php">Mes tâches</a>
			<a class="button button-primary" href="kanban.php" aria-current="page">Tableau Kanban</a>
			<span class="account-status">Connecté : <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></span>
			<form action="kanban.php" method="post">
				<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
				<button class="button button-outline" type="submit" name="action" value="logout">Déconnexion</button>
			</form>
			<button class="theme-toggle" id="theme-toggle" type="button" aria-pressed="false">
				<span class="theme-switch" aria-hidden="true"><span class="theme-switch-knob"></span></span>
				<span id="theme-label">Light mode</span>
			</button>
		</nav>
	</header>

	<main class="kanban-main">
		<input type="hidden" id="kanban-csrf-token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
		<div class="kanban-heading">
			<h1>Tableau Kanban</h1>
			<button class="button button-primary" type="button" data-open-dialog="create-kanban-task">Ajouter une tâche</button>
		</div>

		<?php if ($errors !== []): ?>
			<ul class="registration-feedback registration-errors" role="alert">
				<?php foreach ($errors as $error): ?>
					<li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<dialog class="task-edit-dialog" id="create-kanban-task" aria-labelledby="create-kanban-task-title">
			<form class="kanban-task-form" action="list.php" method="post">
				<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
				<input type="hidden" name="action" value="add">
				<input type="hidden" name="return_to" value="kanban.php">
				<h2 id="create-kanban-task-title">Ajouter une tâche</h2>
				<div class="task-edit-field">
					<label for="new-kanban-task-title">Titre</label>
					<input id="new-kanban-task-title" name="title" type="text" maxlength="72" required>
				</div>
				<div class="task-edit-field">
					<label for="new-kanban-task-description">Description détaillée</label>
					<textarea id="new-kanban-task-description" name="description" maxlength="10000" rows="8"></textarea>
				</div>
				<div class="task-edit-field">
					<label for="new-kanban-task-due-date">Date limite</label>
					<input id="new-kanban-task-due-date" name="due_date" type="date">
				</div>
				<div class="task-edit-field">
					<label for="new-kanban-task-priority">Priorité</label>
					<select id="new-kanban-task-priority" name="priority">
						<option value="low">Basse</option>
						<option value="medium" selected>Moyenne</option>
						<option value="high">Haute</option>
					</select>
				</div>
				<div class="task-edit-actions">
					<button class="button button-outline" type="button" data-close-dialog>Annuler</button>
					<button class="button button-primary" type="submit">Ajouter</button>
				</div>
			</form>
		</dialog>

		<section class="kanban-board" aria-label="Tableau des tâches par statut">
			<?php foreach ($columns as $status => $label): ?>
				<section class="kanban-column" data-status="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>">
					<div class="kanban-column-heading">
						<h2><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></h2>
						<span class="kanban-count"><?= count($tasksByStatus[$status]) ?></span>
					</div>
					<div class="kanban-cards">
						<?php foreach ($tasksByStatus[$status] as $task): ?>
							<?php
							$priority = $task['priority'];
							$priorityClass = 'priority-' . $priority;
							$priorityLabel = $priorityLabels[$priority] ?? 'Moyenne';
							?>
							<article class="kanban-card" draggable="true" data-task-id="<?= (int) $task['id'] ?>">
								<details class="kanban-card-actions">
									<summary aria-label="Actions pour <?= htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8') ?>">...</summary>
									<div class="kanban-card-actions-menu">
										<button class="button button-outline" type="button" data-open-dialog="edit-kanban-task-<?= (int) $task['id'] ?>">Modifier</button>
										<form action="list.php" method="post">
											<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
											<input type="hidden" name="action" value="delete">
											<input type="hidden" name="task_id" value="<?= (int) $task['id'] ?>">
											<input type="hidden" name="return_to" value="kanban.php">
											<button class="button button-danger" type="submit">Supprimer</button>
										</form>
									</div>
								</details>
								<strong class="kanban-card-title<?= $status === 'done' ? ' task-title-complete' : '' ?>">
									<?= htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8') ?>
								</strong>
								<?php if ($task['description'] !== null && $task['description'] !== ''): ?>
									<p class="kanban-card-description">
										<?= nl2br(htmlspecialchars($task['description'], ENT_QUOTES, 'UTF-8')) ?>
									</p>
								<?php endif; ?>
								<div class="kanban-card-meta">
									<span class="priority-tag <?= htmlspecialchars($priorityClass, ENT_QUOTES, 'UTF-8') ?>">
										<?= htmlspecialchars($priorityLabel, ENT_QUOTES, 'UTF-8') ?>
									</span>
									<?php if ($task['due_date'] !== null): ?>
										<?php $formattedDueDate = DateTimeImmutable::createFromFormat('!Y-m-d', $task['due_date']); ?>
										<time datetime="<?= htmlspecialchars($task['due_date'], ENT_QUOTES, 'UTF-8') ?>">
											<?= $formattedDueDate->format('d/m/Y') ?>
										</time>
									<?php endif; ?>
								</div>
								<label class="visually-hidden" for="kanban-status-<?= (int) $task['id'] ?>">Statut de la tâche</label>
								<select class="kanban-status-select" id="kanban-status-<?= (int) $task['id'] ?>" data-task-id="<?= (int) $task['id'] ?>">
									<option value="todo"<?= $status === 'todo' ? ' selected' : '' ?>>À faire</option>
									<option value="in_progress"<?= $status === 'in_progress' ? ' selected' : '' ?>>En cours</option>
									<option value="done"<?= $status === 'done' ? ' selected' : '' ?>>Terminée</option>
								</select>
							</article>
							<dialog class="task-edit-dialog" id="edit-kanban-task-<?= (int) $task['id'] ?>" aria-labelledby="edit-kanban-task-title-<?= (int) $task['id'] ?>">
								<form class="kanban-task-form" action="list.php" method="post">
									<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
									<input type="hidden" name="action" value="update">
									<input type="hidden" name="task_id" value="<?= (int) $task['id'] ?>">
									<input type="hidden" name="return_to" value="kanban.php">
									<h2 id="edit-kanban-task-title-<?= (int) $task['id'] ?>">Modifier la tâche</h2>
									<div class="task-edit-field">
										<label for="kanban-task-title-<?= (int) $task['id'] ?>">Titre</label>
										<input id="kanban-task-title-<?= (int) $task['id'] ?>" name="title" type="text" maxlength="72" value="<?= htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8') ?>" required>
									</div>
									<div class="task-edit-field">
										<label for="kanban-task-description-<?= (int) $task['id'] ?>">Description détaillée</label>
										<textarea id="kanban-task-description-<?= (int) $task['id'] ?>" name="description" maxlength="10000" rows="8"><?= htmlspecialchars($task['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
									</div>
									<div class="task-edit-field">
										<label for="kanban-task-due-date-<?= (int) $task['id'] ?>">Date limite</label>
										<input id="kanban-task-due-date-<?= (int) $task['id'] ?>" name="due_date" type="date" value="<?= htmlspecialchars($task['due_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
									</div>
									<div class="task-edit-field">
										<label for="kanban-task-priority-<?= (int) $task['id'] ?>">Priorité</label>
										<select id="kanban-task-priority-<?= (int) $task['id'] ?>" name="priority">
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
						<?php endforeach; ?>
					</div>
				</section>
			<?php endforeach; ?>
		</section>
	</main>

	<footer>
		TodoList — Une petite étape après l'autre.<br>
		Créé par <a class="footer-link" href="https://github.com/vincent-descales">Vincent D</a>
	</footer>
</body>
</html>
