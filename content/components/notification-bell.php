<?php defined('OPTV') or die(); ?>
<?php
/**
 * Notification bell. Rendered in the header for logged-in users only.
 * The unread count and the panel are filled client-side by notification-bell.js: one row per alert that found something new, and one per unread message.
 */
if (empty($_SESSION["login"]) || empty($config["allow"]["notifications"])) {
    return;
}
?>
<div class="dropdown d-inline notificationBell me-2" id="notificationBell">
	<button class="btn btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="<?= hAttr(L::notifications()) ?>">
		<span class="icon-bell-fill" aria-hidden="true"></span><span class="notificationBellCount badge rounded-pill d-none" id="notificationBellCount"></span>
		<span class="visually-hidden"><?= L::notifications() ?></span>
	</button>
	<div class="dropdown-menu dropdown-menu-end notificationBellMenu">
		<div class="notificationBellHead">
			<span><?= L::notifications() ?></span>
			<button type="button" class="btn btn-sm" id="notificationMarkAllRead"><?= L::notificationMarkAllRead() ?></button>
		</div>
		<div id="notificationBellList" class="notificationBellList"></div>
		<a href="<?= $config["dir"]["root"] ?>/notifications" class="notificationBellFoot"><?= L::notificationViewAll() ?><span class="icon-right-open-big ms-1" aria-hidden="true"></span></a>
	</div>
</div>
