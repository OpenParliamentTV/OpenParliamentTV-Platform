/**
 * The notifications page (content/pages/notifications/page.php): draws the criteria of each alert, brings in the speeches the page holds back, and takes "mark as read" for a message, an alert and the whole page.
 *
 * Relies on the globals `$`, `config` and `CriteriaChips`.
 */
$(function () {
	"use strict";

	var root = config.dir.root || "";

	function post(path) {
		return fetch(root + "/api/v1" + path, { method: "POST", credentials: "same-origin", headers: { "Accept": "application/json" } })
			.then(function (r) { return r.json(); });
	}

	/** The bell shows the unread count and has to follow. */
	function announceChange() {
		document.dispatchEvent(new CustomEvent("optvNotificationsChanged"));
	}

	/** With nothing left to show, the page is loaded anew and says so. */
	function reloadIfEmpty() {
		if (!document.querySelector(".notificationGroup, .notificationMessage")) {
			location.reload();
		}
	}

	/** Fetches further cards of an alert and appends them to one of its two grids. */
	function loadCards(section, read, offset, target) {
		return $.get(root + "/notifications/items", {
			alertID: section.dataset.alertId,
			read: read ? 1 : 0,
			offset: offset
		}).then(function (cards) {
			$(target).append(cards);
		});
	}

	$(".notificationCriteria").each(function () {
		var criteria = {};
		try { criteria = JSON.parse(this.dataset.criteria || "{}") || {}; } catch (e) { /* drawn as no criteria */ }
		CriteriaChips.render(criteria, this, { editable: false });
	});

	// All new speeches of an alert: those the grid holds back on a narrow screen, and those the page was not given.
	$(document).on("click", ".notificationShowAll", function () {
		var section = this.closest(".notificationGroup"),
			button = this,
			shown = parseInt(section.dataset.shown, 10) || 0,
			pending = parseInt(section.dataset.unread, 10) > shown;

		button.disabled = true;
		$.when(pending ? loadCards(section, false, shown, section.querySelector(".notificationNew")) : null).always(function () {
			section.classList.add("expanded");
			$(button).closest(".notificationGroupMore").remove();
		});
	});

	// The speeches of an alert that have been read, a batch at a time, below the new ones. The button counts what is left.
	$(document).on("click", ".notificationShowEarlier", function () {
		var section = this.closest(".notificationGroup"),
			button = this,
			grid = section.querySelector(".notificationEarlier"),
			total = parseInt(section.dataset.read, 10) || 0,
			offset = parseInt(section.dataset.earlierShown, 10) || 0;

		button.disabled = true;
		loadCards(section, true, offset, grid).then(function () {
			// The batch is whatever the server sends; a speech that is no longer public sends no card, so the count goes by the cards that came, and ends when none did.
			var loaded = grid.querySelectorAll(".resultItem").length,
				left = (loaded > offset) ? total - loaded : 0;
			section.dataset.earlierShown = loaded;
			if (left > 0) {
				button.textContent = button.dataset.label.replace("{count}", left);
				button.disabled = false;
			} else {
				$(button).closest(".notificationGroupMore").remove();
			}
		}, function () {
			button.disabled = false;
		});
	});

	$(document).on("click", ".notificationGroupRead", function () {
		var section = this.closest(".notificationGroup");
		this.disabled = true;
		post("/notification/markRead?alertID=" + encodeURIComponent(section.dataset.alertId)).then(function () {
			section.remove();
			announceChange();
			reloadIfEmpty();
		});
	});

	$(document).on("click", ".notificationMessageRead", function () {
		var message = this.closest(".notificationMessage"),
			messages = message.parentNode;
		this.disabled = true;
		post("/notification/markRead?id=" + encodeURIComponent(message.dataset.id)).then(function () {
			message.remove();
			if (!messages.children.length) { messages.remove(); }
			announceChange();
			reloadIfEmpty();
		});
	});

	$("#notificationsMarkAllRead").on("click", function () {
		this.disabled = true;
		post("/notification/markAllRead").then(function () { location.reload(); });
	});

	// "Mark all as read" in the bell's panel empties this page as well.
	document.addEventListener("optvNotificationsRead", function () { location.reload(); });
});
