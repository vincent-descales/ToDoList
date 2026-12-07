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

// Active les transitions après l'application initiale du thème pour éviter une animation au rechargement.
window.requestAnimationFrame(() => {
	window.requestAnimationFrame(() => {
		document.body.classList.add("task-transitions-ready");
	});
});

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

// Enregistre automatiquement le statut dès qu'une nouvelle option est choisie.
document.querySelectorAll(".task-status-form select").forEach((statusSelector) => {
	let submitTimer;
	// Ajoute un gestionnaire d'événement pour détecter les changements de statut dans le sélecteur.
	statusSelector.addEventListener("change", () => {
		const taskCard = statusSelector.closest(".task-entry");
		taskCard.classList.remove("task-complete", "task-in-progress");

		if (statusSelector.value === "done") {
			taskCard.classList.add("task-complete");
		} else if (statusSelector.value === "in_progress") {
			taskCard.classList.add("task-in-progress");
		}

		// Laisse le navigateur jouer la transition avant d'envoyer le nouveau statut au serveur.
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
