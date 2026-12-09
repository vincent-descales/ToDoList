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
	const taskCards = Array.from(taskList.querySelectorAll(".task-entry"));
	const priorityOrder = { low: 0, medium: 1, high: 2 };
	const statusOrder = { todo: 0, in_progress: 1, done: 2 };

	sortTaskList = () => {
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
	};

	taskSort.addEventListener("change", sortTaskList);
	taskSortDirection.addEventListener("change", sortTaskList);
	sortTaskList();
}

// Enregistre automatiquement le statut dès qu'une nouvelle option est choisie.
document.querySelectorAll(".task-status-form select").forEach((statusSelector) => {
	let submitTimer;
	// Ajoute un gestionnaire d'événement pour détecter les changements de statut dans le sélecteur.
	statusSelector.addEventListener("change", () => {
		const taskCard = statusSelector.closest(".task-entry");
		taskCard.dataset.status = statusSelector.value;
		statusSelector.classList.remove("status-done", "status-in-progress");
		const isDone = statusSelector.value === "done";

		if (isDone) {
			statusSelector.classList.add("status-done");
		} else if (statusSelector.value === "in_progress") {
			statusSelector.classList.add("status-in-progress");
		}
		taskCard.querySelector(".task-title").classList.toggle("task-title-complete", isDone);
		if (
			taskSort instanceof HTMLSelectElement
			&& taskSortDirection instanceof HTMLSelectElement
			&& taskSort.value === "status"
		) {
			sortTaskList();
		}

		// Laisse le temps de voir le nouveau statut et son ordre avant de recharger la liste.
		window.clearTimeout(submitTimer);
		submitTimer = window.setTimeout(() => statusSelector.form.requestSubmit(), 1500);
	});
});

// Gère l'ouverture et la fermeture des dialogues modaux (fenêtres contextuelles) pour les tâches.
document.querySelectorAll("[data-open-dialog]").forEach((openButton) => {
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
});
