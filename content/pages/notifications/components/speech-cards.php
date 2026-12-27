<?php defined('OPTV') or die(); ?>
<?php
/**
 * The speeches an alert found, as the platform's speech cards: the bare cards, for a `.resultList` to hold. The notifications page renders its first cards with it and fetches the following ones through /notifications/items.
 *
 * @var array $hits      Search hits, in the order to show them (pageNotificationHits())
 * @var array $criteria  The criteria of the alert that found them; every link carries them, so the player shows the passages the alert matched
 */

require_once(__DIR__ . '/../../../../modules/utilities/security.php');
require_once(__DIR__ . '/../../../../modules/entities/media.php');
require_once(__DIR__ . '/../../../../modules/notifications/inbox.php');

$criteriaQuery = notificationCriteriaQueryString($criteria);

foreach ($hits as $hit) {
	$mediaItem = mediaQueueNode($hit);
	$itemHref = $config["dir"]["root"].'/media/'.rawurlencode($hit["id"]).'?'.$criteriaQuery;
	$mediaItemOptions = [
		"href" => $itemHref,
		"snippetHrefBase" => $itemHref,
		"snippets" => $hit["_finds"] ?? null,
		// An alert without a search term has no passages to quote: its cards show how the speech begins.
		"excerpt" => empty($hit["_finds"]) ? mediaBuildExcerpt($hit, 400) : null,
	];
	include(__DIR__ . '/../../../components/media-item.php');
}
