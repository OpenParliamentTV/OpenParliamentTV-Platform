<?php defined('OPTV') or die(); ?>
<?php $this->layout('layout/default') ?>
<?php
/**
 * The notifications page, organised by alert: the unread messages, and below them every alert that found something new, with its new speeches as cards.
 *
 * Nothing here is ticked off one by one. A speech is read once it has been opened; an alert and the page each have one "mark as read". Speeches that have been read leave the grid and can be brought back below it.
 *
 * @var array[] $groups    The alerts with unread notifications (notificationGetAlertGroups()), each with the `hits` of its first new speeches
 * @var array[] $messages  The unread messages (notification rows)
 */

require_once(__DIR__ . '/../../../modules/utilities/security.php');
require_once(__DIR__ . '/../../../modules/notifications/inbox.php');

// A message links to wherever its author pointed it; only a web address or a path on this site becomes a link.
$safeLink = function ($url) {
	$url = (string)$url;
	return ($url !== '' && ($url[0] === '/' || preg_match('~^https?://~i', $url))) ? $url : null;
};
?>
<main class="container-fluid subpage notificationsPage">

	<div class="notificationsHeader">
		<h2><?= L::notifications(); ?></h2>
		<div class="notificationsActions">
			<?php if ($groups || $messages): ?>
			<button type="button" class="btn btn-sm btn-outline-primary" id="notificationsMarkAllRead"><span class="icon-ok me-1"></span><?= L::notificationMarkAllRead(); ?></button>
			<?php endif; ?>
			<a class="btn btn-sm btn-outline-primary" href="<?= $config["dir"]["root"] ?>/manage/alerts"><span class="icon-bell-fill me-1"></span><?= L::alertManageTitle(); ?></a>
		</div>
	</div>

	<?php if (!$groups && !$messages): ?>
	<p class="notificationsEmpty"><?= L::notificationNone(); ?></p>
	<?php endif; ?>

	<?php if ($messages): ?>
	<div class="notificationMessages">
		<?php foreach ($messages as $message):
			$messageLink = $safeLink($message["NotificationLink"]);
		?>
		<div class="notificationMessage" data-id="<?= hAttr($message["NotificationID"]) ?>">
			<span class="icon-mail-alt" aria-hidden="true"></span>
			<div class="notificationMessageText">
				<h3><?php if ($messageLink): ?><a href="<?= hAttr($messageLink) ?>"><?= h($message["NotificationTitle"]) ?></a><?php else: ?><?= h($message["NotificationTitle"]) ?><?php endif; ?></h3>
				<?php if (!empty($message["NotificationBody"])): ?>
				<div><?= h($message["NotificationBody"]) ?></div>
				<?php endif; ?>
			</div>
			<div class="notificationMessageDate"><?= h(date("d.m.Y", strtotime($message["NotificationCreated"]))) ?></div>
			<button type="button" class="btn btn-sm btn-outline-primary notificationMessageRead" title="<?= hAttr(L::markRead()) ?>" aria-label="<?= hAttr(L::markRead()) ?>"><span class="icon-ok"></span></button>
		</div>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>

	<?php foreach ($groups as $group):
		$shown = count($group["hits"]);
		// The whole of what the alert finds, newest first, which is where its new speeches are.
		$playUrl = alertCriteriaSearchUrl($group["criteria"], ["sort" => "date-desc", "playresults" => 1]);
	?>
	<section class="notificationGroup" id="alert-<?= hAttr($group["alertID"]) ?>" data-alert-id="<?= hAttr($group["alertID"]) ?>" data-unread="<?= hAttr($group["unread"]) ?>" data-read="<?= hAttr($group["read"]) ?>" data-shown="<?= hAttr(OPTV_NOTIFICATIONS_INITIAL) ?>">
		<div class="notificationGroupHeader">
			<div class="notificationCriteria" data-criteria="<?= hAttr(json_encode($group["criteria"], JSON_UNESCAPED_UNICODE)) ?>"></div>
			<div class="notificationGroupCount"><?= str_replace('{count}', '<strong>'.h($group["unread"]).'</strong>', L::notificationNewCount()) ?></div>
			<div class="notificationGroupActions">
				<?php if (!empty($group["criteria"])): ?>
				<a class="btn btn-sm btn-primary rounded-pill" href="<?= hAttr($playUrl) ?>"><?= L::playlistPlayAll(); ?><span class="icon-play-1 ms-1"></span></a>
				<?php endif; ?>
				<button type="button" class="btn btn-sm btn-outline-primary notificationGroupRead"><span class="icon-ok me-1"></span><?= L::markRead(); ?></button>
			</div>
		</div>

		<div class="resultList notificationNew row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4">
			<?php $this->insert('pages/notifications/components/speech-cards', ['hits' => $group["hits"], 'criteria' => $group["criteria"]]) ?>
		</div>
		<?php if ($group["unread"] > 3): /* The button stands wherever the grid holds back some of its cards: always when there are more than it was given, and on a narrow screen from the fourth on */ ?>
		<div class="notificationGroupMore notificationMoreNew<?= ($group["unread"] <= $shown) ? ' allLoaded' : '' ?>">
			<button type="button" class="btn btn-sm btn-outline-primary notificationShowAll"><?= h(str_replace('{count}', $group["unread"], L::notificationShowAll())) ?></button>
		</div>
		<?php endif; ?>

		<div class="resultList notificationEarlier row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4"></div>
		<?php if ($group["read"] > 0): ?>
		<div class="notificationGroupMore">
			<button type="button" class="btn btn-sm notificationShowEarlier" data-label="<?= hAttr(L::notificationEarlier()) ?>"><?= h(str_replace('{count}', $group["read"], L::notificationEarlier())) ?></button>
		</div>
		<?php endif; ?>
	</section>
	<?php endforeach; ?>

</main>
<script type="text/javascript" src="<?= $config["dir"]["root"] ?>/content/pages/notifications/client/notifications-page.js?v=<?= $config["version"] ?>"></script>
