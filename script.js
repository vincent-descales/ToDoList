// Script pour gérer le basculement entre le mode clair et le mode sombre dans l'application TodoList.

// Récupère les éléments du DOM pour le bouton de bascule de thème et son label.
const themeToggle = document.querySelector("#theme-toggle");
const themeLabel = document.querySelector("#theme-label");

// localStorage conserve ce choix dans le navigateur, même après un changement de page.
const savedTheme = localStorage.getItem("todolist-theme");
// Vérifie si le thème enregistré est "dark" pour déterminer l'état initial du mode sombre.
const shouldUseDarkMode = savedTheme === "dark";

// Restaure le thème et synchronise le texte et l'état accessible du bouton. Si true, le mode sombre est activé ; sinon, le mode clair est utilisé.
document.body.classList.toggle("dark-mode", shouldUseDarkMode);
// Met à jour le texte du label et l'état accessible du bouton en fonction du thème actuel.
themeLabel.textContent = shouldUseDarkMode ? "Dark mode" : "Light mode";
// Met à jour l'état accessible du bouton pour refléter le thème actuel.
themeToggle.setAttribute("aria-pressed", shouldUseDarkMode);

// Ajoute un gestionnaire d'événement pour basculer le thème et mettre à jour le texte et l'état accessible du bouton.
themeToggle.addEventListener("click", () => {
	// Bascule le mode sombre et récupère l'état actuel après la bascule.
	const isDarkMode = document.body.classList.toggle("dark-mode");
	
	// Met à jour le texte du label pour refléter le thème actuel.
	themeLabel.textContent = isDarkMode ? "Dark mode" : "Light mode";
	// Met à jour l'état accessible du bouton pour refléter le nouveau thème.
	themeToggle.setAttribute("aria-pressed", isDarkMode);
	// Enregistre le nouveau choix pour le prochain chargement d'une page.
	localStorage.setItem("todolist-theme", isDarkMode ? "dark" : "light");
});

// Regroupe les références utilisées pour trier les cartes.
const taskSort = document.querySelector("#task-sort");
const taskSortDirection = document.querySelector("#task-sort-direction");
const taskList = document.querySelector(".task-list");
let sortTaskList = () => {};

// Tri des tâches en fonction de la priorité, du titre ou du statut, dans l'ordre croissant ou décroissant.
if (
	taskSort instanceof HTMLSelectElement
	&& taskSortDirection instanceof HTMLSelectElement
	&& taskList instanceof HTMLElement
) {
	let taskCards = Array.from(taskList.querySelectorAll(".task-entry"));
	const priorityOrder = { low: 0, medium: 1, high: 2 };
	const statusOrder = { todo: 0, in_progress: 1, done: 2 };

	sortTaskList = () => {
		taskCards = Array.from(taskList.querySelectorAll(".task-entry"));
		const sortedTasks = [...taskCards]; // Crée une copie du tableau des cartes de tâches pour éviter de modifier l'ordre original.
		const direction = taskSortDirection.value === "descending" ? -1 : 1;

		if (taskSort.value === "priority") {
			sortedTasks.sort((first, second) =>
				direction * (priorityOrder[first.dataset.priority] - priorityOrder[second.dataset.priority])
			);
		} else if (taskSort.value === "alphabetical") {
			sortedTasks.sort((first, second) => {
				const firstLetter = Array.from(first.dataset.title.trim())[0] ?? "";
				const secondLetter = Array.from(second.dataset.title.trim())[0] ?? "";
				return direction * firstLetter.localeCompare(secondLetter, "fr", { sensitivity: "base" });
			});
		} else if (taskSort.value === "status") {
			sortedTasks.sort((first, second) =>
				direction * (statusOrder[first.dataset.status] - statusOrder[second.dataset.status])
			);
		}

		sortedTasks.forEach((taskCard) => taskList.append(taskCard));
			taskCards = Array.from(taskList.querySelectorAll(".task-entry"));
	};

	taskSort.addEventListener("change", sortTaskList);
	taskSortDirection.addEventListener("change", sortTaskList);
	sortTaskList();
}

// Affiche les erreurs serveur sous forme d'une alerte lisible.
const showTaskErrors = (payload) => {
	const message = Array.isArray(payload?.errors)
		? payload.errors.join("\n")
		: "Impossible d’enregistrer cette modification.";
	window.alert(message);
};

// Envoie un formulaire au serveur sans recharger la page et vérifie la réponse JSON.
const submitTaskRequest = async (form) => {
	const formData = new FormData(form);
	formData.set("ajax", "1");
	const endpoint = new URL("list.php", window.location.href);
	const response = await fetch(endpoint, {
		method: "POST",
		body: formData,
		headers: { "X-Requested-With": "XMLHttpRequest" },
		credentials: "same-origin",
		redirect: "manual",
	});
	if (response.type === "opaqueredirect" || response.status === 0) {
		throw {
			errors: ["Votre session a peut-être expiré. Rechargez la page puis reconnectez-vous."],
		};
	}
	const responseText = await response.text();
	let payload;
	try {
		payload = JSON.parse(responseText);
	} catch {
		const responseStart = responseText.trim().replace(/\s+/g, " ").slice(0, 180);
		throw {
			errors: [
				`Le serveur a répondu avec du contenu non JSON (${response.status}).`
				+ (responseStart ? ` Début de la réponse : ${responseStart}` : ""),
			],
		};
	}
	if (!response.ok || !payload.success) {
		throw payload;
	}
	return payload;
};

// Protège les données insérées dans le HTML généré côté navigateur.
const escapeHtml = (value) => String(value ?? "").replace(/[&<>"']/g, (character) => ({
	"&": "&amp;",
	"<": "&lt;",
	">": "&gt;",
	'"': "&quot;",
	"'": "&#039;",
})[character]);

const formatTaskDate = (dateValue) => {
	if (!dateValue) {
		return "";
	}
	const [year, month, day] = dateValue.split("-");
	return `${day}/${month}/${year}`;
};

// Actualise le contenu d'une carte existante après sa modification.
const updateTaskCard = (taskCard, task) => {
	taskCard.dataset.priority = task.priority;
	taskCard.dataset.title = task.title;

	const title = taskCard.querySelector(".task-title");
	title.textContent = task.title;
	title.classList.toggle("task-title-complete", taskCard.dataset.status === "done");

	const priorityLabels = { low: "Basse", medium: "Moyenne", high: "Haute" };
	const meta = taskCard.querySelector(".task-meta");
	meta.innerHTML = task.due_date
		? `<li class="task-date">Échéance : <time datetime="${escapeHtml(task.due_date)}">${formatTaskDate(task.due_date)}</time></li>
			<li class="task-priority">Priorité : <span class="priority-tag priority-${escapeHtml(task.priority)}">${priorityLabels[task.priority]}</span></li>`
		: `<li class="task-priority">Priorité : <span class="priority-tag priority-${escapeHtml(task.priority)}">${priorityLabels[task.priority]}</span></li>`;

	let descriptionContainer = taskCard.querySelector(".task-description");
	if (!task.description) {
		descriptionContainer?.remove();
	} else {
		if (!descriptionContainer) {
			descriptionContainer = document.createElement("div");
			descriptionContainer.className = "task-description";
			taskCard.querySelector(".task-actions").before(descriptionContainer);
		}
		descriptionContainer.innerHTML = `
			<p class="task-details task-details-collapsed">${escapeHtml(task.description).replace(/\r?\n/g, "<br>")}</p>
			<button class="task-description-toggle" type="button" aria-expanded="false" aria-label="Afficher toute la description" hidden>
				<svg viewBox="0 0 24 24" aria-hidden="true">
					<path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				<span class="visually-hidden task-description-toggle-label">Afficher toute la description</span>
			</button>`;
		setupDescriptionContainer(descriptionContainer);
	}

	const titleInput = taskCard.querySelector(".task-edit-form input[name='title']");
	const descriptionInput = taskCard.querySelector(".task-edit-form textarea[name='description']");
	const dueDateInput = taskCard.querySelector(".task-edit-form input[name='due_date']");
	const priorityInput = taskCard.querySelector(".task-edit-form select[name='priority']");
	titleInput.value = task.title;
	descriptionInput.value = task.description ?? "";
	dueDateInput.value = task.due_date ?? "";
	priorityInput.value = task.priority;
};

// Construît une nouvelle carte complète lorsqu'une tâche est ajoutée.
const createTaskCard = (task, csrfToken) => {
	const priorityLabels = { low: "Basse", medium: "Moyenne", high: "Haute" };
	const taskId = task.id;
	const article = document.createElement("article");
	article.className = "task-entry";
	article.dataset.priority = task.priority;
	article.dataset.status = "todo";
	article.dataset.title = task.title;
	article.innerHTML = `
		<div class="task-entry-heading">
			<form class="task-status-form" action="list.php" method="post">
				<input type="hidden" name="csrf_token" value="${escapeHtml(csrfToken)}">
				<input type="hidden" name="action" value="set_status">
				<input type="hidden" name="task_id" value="${taskId}">
				<label class="visually-hidden" for="task-status-${taskId}">Statut de la tâche</label>
				<select id="task-status-${taskId}" name="status">
					<option value="todo" selected>À faire</option>
					<option value="in_progress">En cours</option>
					<option value="done">Terminée</option>
				</select>
			</form>
			<strong class="task-title">${escapeHtml(task.title)}</strong>
		</div>
		<ul class="task-meta">
			${task.due_date ? `<li class="task-date">Échéance : <time datetime="${escapeHtml(task.due_date)}">${formatTaskDate(task.due_date)}</time></li>` : ""}
			<li class="task-priority">Priorité : <span class="priority-tag priority-${escapeHtml(task.priority)}">${priorityLabels[task.priority]}</span></li>
		</ul>
		${task.description ? `
			<div class="task-description">
				<p class="task-details task-details-collapsed">${escapeHtml(task.description).replace(/\r?\n/g, "<br>")}</p>
				<button class="task-description-toggle" type="button" aria-expanded="false" aria-label="Afficher toute la description" hidden>
					<svg viewBox="0 0 24 24" aria-hidden="true">
						<path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
					<span class="visually-hidden task-description-toggle-label">Afficher toute la description</span>
				</button>
			</div>` : ""}
		<div class="task-actions">
			<button class="button button-outline" type="button" data-open-dialog="edit-task-${taskId}">Modifier</button>
			<form action="list.php" method="post">
				<input type="hidden" name="csrf_token" value="${escapeHtml(csrfToken)}">
				<input type="hidden" name="action" value="delete">
				<input type="hidden" name="task_id" value="${taskId}">
				<button class="button button-danger" type="submit">Supprimer</button>
			</form>
		</div>
		<dialog class="task-edit-dialog" id="edit-task-${taskId}" aria-labelledby="edit-task-title-${taskId}">
			<form class="task-edit-form" action="list.php" method="post">
				<input type="hidden" name="csrf_token" value="${escapeHtml(csrfToken)}">
				<input type="hidden" name="action" value="update">
				<input type="hidden" name="task_id" value="${taskId}">
				<h2 id="edit-task-title-${taskId}">Modifier la tâche</h2>
				<div class="task-edit-field"><label for="task-title-${taskId}">Titre</label><input id="task-title-${taskId}" name="title" type="text" maxlength="72" value="${escapeHtml(task.title)}" required></div>
				<div class="task-edit-field"><label for="task-details-${taskId}">Description détaillée</label><textarea id="task-details-${taskId}" name="description" maxlength="10000" rows="8">${escapeHtml(task.description ?? "")}</textarea><small id="task-details-help-${taskId}">Jusqu’à 10 000 caractères.</small></div>
				<div class="task-edit-field"><label for="task-due-date-${taskId}">Date limite</label><input id="task-due-date-${taskId}" name="due_date" type="date" value="${escapeHtml(task.due_date ?? "")}"></div>
				<div class="task-edit-field"><label for="task-priority-${taskId}">Priorité</label><select id="task-priority-${taskId}" name="priority"><option value="low"${task.priority === "low" ? " selected" : ""}>Basse</option><option value="medium"${task.priority === "medium" ? " selected" : ""}>Moyenne</option><option value="high"${task.priority === "high" ? " selected" : ""}>Haute</option></select></div>
				<div class="task-edit-actions"><button class="button button-outline" type="button" data-close-dialog>Annuler</button><button class="button button-primary" type="submit">Enregistrer</button></div>
			</form>
		</dialog>`;

	setupStatusSelector(article.querySelector(".task-status-form select"));
	article.querySelectorAll(".task-description").forEach(setupDescriptionContainer);
	setupTaskDialog(article.querySelector("[data-open-dialog]"));
	setupDeleteForm(article.querySelector(".task-actions form"));
	setupUpdateForm(article.querySelector(".task-edit-form"));
	return article;
};

// Met à jour le statut après un changement, puis tente l'enregistrement différé.
const setupStatusSelector = (statusSelector) => {
	let submitTimer;
	statusSelector.addEventListener("change", () => {
		const taskCard = statusSelector.closest(".task-entry");
		const previousStatus = taskCard.dataset.status;
		taskCard.dataset.status = statusSelector.value;
		statusSelector.classList.remove("status-done", "status-in-progress");
		const isDone = statusSelector.value === "done";

		if (isDone) {
			statusSelector.classList.add("status-done");
		} else if (statusSelector.value === "in_progress") {
			statusSelector.classList.add("status-in-progress");
		}
		taskCard.querySelector(".task-title").classList.toggle("task-title-complete", isDone);

		window.clearTimeout(submitTimer);
		submitTimer = window.setTimeout(async () => {
			try {
				await submitTaskRequest(statusSelector.form);
				if (
					taskSort instanceof HTMLSelectElement
					&& taskSortDirection instanceof HTMLSelectElement
					&& taskSort.value === "status"
				) {
					sortTaskList();
				}
			} catch (payload) {
				taskCard.dataset.status = previousStatus;
				statusSelector.value = previousStatus;
				statusSelector.classList.remove("status-done", "status-in-progress");
				statusSelector.classList.toggle("status-done", previousStatus === "done");
				statusSelector.classList.toggle("status-in-progress", previousStatus === "in_progress");
				taskCard.querySelector(".task-title").classList.toggle("task-title-complete", previousStatus === "done");
				showTaskErrors(payload);
			}
		}, 1500);
	});
};

document.querySelectorAll(".task-status-form select").forEach(setupStatusSelector);

// Limite une longue description à deux lignes et gère son bouton d'ouverture/fermeture.
const setupDescriptionContainer = (descriptionContainer) => {
	const description = descriptionContainer.querySelector(".task-details");
	const toggleButton = descriptionContainer.querySelector(".task-description-toggle");
	const toggleLabel = descriptionContainer.querySelector(".task-description-toggle-label");

	if (!(description instanceof HTMLElement) || !(toggleButton instanceof HTMLButtonElement)) {
		return;
	}

	const updateDescriptionOverflow = () => {
		const wasExpanded = toggleButton.getAttribute("aria-expanded") === "true";
		description.classList.toggle("task-details-collapsed", !wasExpanded);

		const hasOverflow = description.scrollHeight > description.clientHeight + 1;
		toggleButton.hidden = !wasExpanded && !hasOverflow;

		if (!wasExpanded && !hasOverflow) {
			description.classList.remove("task-details-collapsed");
		}
	};

	toggleButton.addEventListener("click", () => {
		const isExpanded = toggleButton.getAttribute("aria-expanded") === "true";
		const nextExpanded = !isExpanded;

		toggleButton.setAttribute("aria-expanded", String(nextExpanded));
		toggleButton.setAttribute("aria-label", nextExpanded ? "Réduire la description" : "Afficher toute la description");
		toggleLabel.textContent = nextExpanded ? "Réduire la description" : "Afficher toute la description";
		description.classList.toggle("task-details-collapsed", !nextExpanded);
		toggleButton.classList.toggle("task-description-toggle-expanded", nextExpanded);
	});

	requestAnimationFrame(updateDescriptionOverflow);
	window.addEventListener("resize", updateDescriptionOverflow);
};

// Limite les descriptions longues à deux lignes et permet de les développer ou de les replier.
document.querySelectorAll(".task-description").forEach(setupDescriptionContainer);

// Configure l'ouverture et la fermeture d'une boîte de modification.
const setupTaskDialog = (openButton) => {
	if (!(openButton instanceof HTMLButtonElement)) {
		return;
	}
	// Récupère l'ID du dialogue à ouvrir à partir de l'attribut data-open-dialog du bouton.
	const dialogId = openButton.dataset.openDialog;
	// Récupère l'élément du dialogue correspondant à l'ID.
	const dialog = dialogId ? document.getElementById(dialogId) : null;
	// Vérifie si l'élément récupéré est bien un élément <dialog> HTML. Si ce n'est pas le cas, la fonction retourne sans rien faire.
	if (!(dialog instanceof HTMLDialogElement)) {
		return;
	}
	// Ajoute un gestionnaire d'événement pour ouvrir le dialogue lorsque le bouton est cliqué.
	openButton.addEventListener("click", () => dialog.showModal());

	// Ajoute un gestionnaire d'événement pour fermer le dialogue lorsque le bouton de fermeture est cliqué.
	dialog.querySelector("[data-close-dialog]")?.addEventListener("click", () => {
		dialog.close();
	});
	// Ajoute un gestionnaire d'événement pour fermer le dialogue lorsque l'utilisateur clique en dehors du contenu du dialogue.
	dialog.addEventListener("click", (event) => {
		if (event.target === dialog) {
			dialog.close();
		}
	});
};

// Enregistre les modifications d'une tâche sans fermer la page.
const setupUpdateForm = (form) => {
	if (!(form instanceof HTMLFormElement)) {
		return;
	}
	form.addEventListener("submit", async (event) => {
		event.preventDefault();
		try {
			const payload = await submitTaskRequest(form);
			const taskCard = form.closest(".task-entry");
			updateTaskCard(taskCard, payload.task);
			form.closest("dialog").close();
			if (taskSort instanceof HTMLSelectElement && taskSortDirection instanceof HTMLSelectElement) {
				sortTaskList();
			}
		} catch (payload) {
			showTaskErrors(payload);
		}
	});
};

// Supprime une tâche côté serveur puis retire immédiatement sa carte.
const setupDeleteForm = (form) => {
	if (!(form instanceof HTMLFormElement)) {
		return;
	}
	form.addEventListener("submit", async (event) => {
		event.preventDefault();
		try {
			const payload = await submitTaskRequest(form);
			form.closest(".task-entry")?.remove();
			if (taskSort instanceof HTMLSelectElement && taskSortDirection instanceof HTMLSelectElement) {
				sortTaskList();
			}
			if (payload.task.id && !taskList.querySelector(".task-entry")) {
				const emptyMessage = document.createElement("p");
				emptyMessage.className = "hero-copy";
				emptyMessage.textContent = "Aucune tâche pour le moment. Ajoutez-en une ci-dessus.";
				taskList.before(emptyMessage);
			}
		} catch (payload) {
			showTaskErrors(payload);
		}
	});
};

// Gère l'ouverture et la fermeture des dialogues modaux (fenêtres contextuelles) pour les tâches.
document.querySelectorAll("[data-open-dialog]").forEach(setupTaskDialog);
document.querySelectorAll(".task-edit-form").forEach(setupUpdateForm);
document.querySelectorAll(".task-actions form").forEach(setupDeleteForm);

// Crée une nouvelle carte directement après l'ajout réussi d'une tâche.
const taskCreateForm = document.querySelector(".task-create-form");
if (taskCreateForm instanceof HTMLFormElement) {
	taskCreateForm.addEventListener("submit", async (event) => {
		event.preventDefault();
		try {
			const payload = await submitTaskRequest(taskCreateForm);
			const csrfInput = taskCreateForm.querySelector("[name='csrf_token']");
			const csrfToken = csrfInput instanceof HTMLInputElement ? csrfInput.value : "";

			let activeTaskList = document.querySelector(".task-list");
			if (!(activeTaskList instanceof HTMLElement)) {
				const section = document.querySelector("#task-list-title")?.closest("section");
				document.querySelector(".hero-copy")?.remove();
				activeTaskList = document.createElement("div");
				activeTaskList.className = "task-list";
				section.append(activeTaskList);
			}

			activeTaskList.append(createTaskCard(payload.task, csrfToken));
			taskCreateForm.reset();
			if (taskSort instanceof HTMLSelectElement && taskSortDirection instanceof HTMLSelectElement) {
				sortTaskList();
			}
		} catch (payload) {
			showTaskErrors(payload);
		}
	});
}

// Déplace une tâche entre les colonnes du tableau Kanban et conserve son statut en base.
if (document.querySelector(".kanban-board")) {
	const csrfInput = document.querySelector("#kanban-csrf-token");
	const csrfToken = csrfInput instanceof HTMLInputElement ? csrfInput.value : "";

	document.querySelectorAll(".kanban-card-actions").forEach((menu) => {
		menu.addEventListener("toggle", () => {
			if (menu.open) {
				document.querySelectorAll(".kanban-card-actions[open]").forEach((openMenu) => {
					if (openMenu !== menu) {
						openMenu.open = false;
					}
				});
			}
		});
	});

	const updateKanbanCounts = () => {
		document.querySelectorAll(".kanban-column").forEach((column) => {
			const count = column.querySelector(".kanban-count");
			const cards = column.querySelectorAll(".kanban-card");
			if (count) {
				count.textContent = String(cards.length);
			}
		});
	};

	const saveKanbanStatus = async (taskId, status) => {
		const formData = new FormData();
		formData.set("ajax", "1");
		formData.set("csrf_token", csrfToken);
		formData.set("action", "set_status");
		formData.set("task_id", String(taskId));
		formData.set("status", status);

		const response = await fetch(new URL("kanban.php", window.location.href), {
			method: "POST",
			body: formData,
			headers: { "X-Requested-With": "XMLHttpRequest" },
			credentials: "same-origin",
		});
		const payload = await response.json();
		if (!response.ok || !payload.success) {
			throw payload;
		}
	};

	document.querySelectorAll(".kanban-status-select").forEach((statusSelect) => {
		statusSelect.addEventListener("change", async () => {
			const card = statusSelect.closest(".kanban-card");
			const targetColumn = document.querySelector(
				`.kanban-column[data-status="${CSS.escape(statusSelect.value)}"]`
			);
			const previousColumn = card.closest(".kanban-column");
			const previousStatus = statusSelect.dataset.previousStatus ?? previousColumn.dataset.status;

			if (!targetColumn) {
				return;
			}

			targetColumn.querySelector(".kanban-cards").append(card);
			card.querySelector(".kanban-card-title")?.classList.toggle(
				"task-title-complete",
				statusSelect.value === "done"
			);
			updateKanbanCounts();

			try {
				await saveKanbanStatus(statusSelect.dataset.taskId, statusSelect.value);
				statusSelect.dataset.previousStatus = statusSelect.value;
			} catch (payload) {
				const sourceColumn = document.querySelector(
					`.kanban-column[data-status="${CSS.escape(previousStatus)}"]`
				);
				sourceColumn?.querySelector(".kanban-cards").append(card);
				statusSelect.value = previousStatus;
				card.querySelector(".kanban-card-title")?.classList.toggle(
					"task-title-complete",
					previousStatus === "done"
				);
				updateKanbanCounts();
				showTaskErrors(payload);
			}
		});
		statusSelect.dataset.previousStatus = statusSelect.value;
	});

	let draggedCard = null;
	document.querySelectorAll(".kanban-card").forEach((card) => {
		card.addEventListener("dragstart", () => {
			draggedCard = card;
			card.classList.add("is-dragging");
		});

		card.addEventListener("dragend", () => {
			card.classList.remove("is-dragging");
			draggedCard = null;
			document.querySelectorAll(".kanban-column").forEach((column) => {
				column.classList.remove("is-drag-over");
			});
		});
	});

	document.querySelectorAll(".kanban-column").forEach((column) => {
		column.addEventListener("dragover", (event) => {
			event.preventDefault();
			column.classList.add("is-drag-over");
		});

		column.addEventListener("dragleave", (event) => {
			if (!column.contains(event.relatedTarget)) {
				column.classList.remove("is-drag-over");
			}
		});

		column.addEventListener("drop", async (event) => {
			event.preventDefault();
			column.classList.remove("is-drag-over");
			if (!draggedCard) {
				return;
			}

			const previousColumn = draggedCard.closest(".kanban-column");
			const previousStatus = previousColumn.dataset.status;
			const nextStatus = column.dataset.status;
			const statusSelect = draggedCard.querySelector(".kanban-status-select");
			column.querySelector(".kanban-cards").append(draggedCard);
			statusSelect.value = nextStatus;
			statusSelect.dataset.previousStatus = nextStatus;
			draggedCard.querySelector(".kanban-card-title")?.classList.toggle(
				"task-title-complete",
				nextStatus === "done"
			);
			updateKanbanCounts();

			try {
				await saveKanbanStatus(draggedCard.dataset.taskId, nextStatus);
			} catch (payload) {
				previousColumn.querySelector(".kanban-cards").append(draggedCard);
				statusSelect.value = previousStatus;
				statusSelect.dataset.previousStatus = previousStatus;
				draggedCard.querySelector(".kanban-card-title")?.classList.toggle(
					"task-title-complete",
					previousStatus === "done"
				);
				updateKanbanCounts();
				showTaskErrors(payload);
			}
		});
	});
}
