<?php defined('OPTV') or die(); ?>
<?php
/**
 * Search-grid adapter for the shared speech card.
 *
 * Turns one search hit into the card's inputs — the ?person= highlighting, the
 * snippet links carrying the current filters, the add-to-playlist button — and
 * hands off to media-item.php, which owns the markup.
 *
 * @var array $mediaItem        mediaQueueNode($result_item), built by result-grid.php
 * @var array $result_item      The raw search hit (for _finds and parliament)
 * @var array $allowedParams    Current filters, carried into every link
 * @var string $highlightedName Speaker label, ?person= match wrapped in <em>
 * @var string|null $sortFactor 'topic' groups by agenda item, so the card drops its title
 * @var string $resultView      'grid', 'list' or 'timeline' (result-grid.php)
 * @var string $timelineUnit    What a group of the timeline is: 'day', 'topic', 'hour' or 'speech' (result-grid.php)
 * @var string $formattedDate   The speech's date, d.m.Y
 */

require_once(__DIR__ . '/../../modules/utilities/security.php');

$paramStr = preg_replace('/(%5B)\d+(%5D=)/i', '$1$2', http_build_query($allowedParams));
$itemHref = $config["dir"]["root"].'/media/'.rawurlencode($result_item["id"]).'?'.$paramStr;

$itemActions = '';
// Add-to-playlist: snapshots this speech with its current search hits as
// segments, so the playlist replays exactly the passages that matched.
if (!empty($_SESSION["login"]) && !empty($config["allow"]["playlists"])) {
	// Built with sprintf rather than json_encode: this instance runs
	// serialize_precision=100, which would spell every timecode out to
	// 50 digits inside the attribute. Milliseconds are ample here.
	$itemSegmentsJson = [];
	foreach (($mediaItem["segments"] ?: []) as $segment) {
		$itemSegmentsJson[] = sprintf('{"start":%.3F,"end":%.3F}', $segment["start"], $segment["end"]);
	}
	$itemSegmentsJson = $itemSegmentsJson ? '['.implode(',', $itemSegmentsJson).']' : '';

	$itemActions = '<button type="button" class="btn btn-sm addToPlaylistButton"'
		.' data-media-id="'.hAttr($result_item["id"]).'"'
		.' data-parliament="'.hAttr($mediaItem["attributes"]["parliament"] ?? '').'"'
		.($itemSegmentsJson ? ' data-segments="'.hAttr($itemSegmentsJson).'"' : '')
		.' title="'.hAttr(L::playlistAddTo()).'"><span class="icon-plus"></span></button>';
}

$mediaItemOptions = [
	"href" => $itemHref,
	"snippetHrefBase" => $itemHref,
	"speakerHtml" => $highlightedName,
	"showTitle" => ($sortFactor == null || $sortFactor != 'topic'),
	"snippets" => $result_item["_finds"] ?? null,
	// Without passages to quote, the card shows how the speech begins: three
	// lines, which the stylesheet cuts off. It gets more text than they hold at
	// any width, far more in the list, whose rows are as wide as the page.
	"excerpt" => empty($result_item["_finds"]) ? mediaBuildExcerpt($result_item, $resultView === 'list' ? 1200 : 400) : null,
	"actionsHtml" => $itemActions,
];

if ($resultView === 'list') {
	// A row: the agenda item has its own column, and the hit count stands in
	// for the passages while the row is closed. A row without hits opens to
	// the beginning of the speech.
	$mediaItemOptions["classes"] = '';
	$mediaItemOptions["showTitle"] = true;
	$mediaItemOptions["showHitCount"] = true;
} elseif ($resultView === 'timeline') {
	// A card on the time axis: data-group is the group it belongs to within
	// its day and the name of that group on the axis — the sitting day, or the
	// agenda item when sorting by topic; in a list that lies within a session
	// the hour, and within an agenda item the time the speech began, where
	// every speech is a group of its own. data-date is the day, for the marker
	// on the time period filter and for the date the timeline puts before a
	// time; data-time is the time the speech began, from which the timeline
	// takes the time an agenda item began.
	$itemTime = optvFormatDate($mediaItem["attributes"]["dateStart"], "H:i");
	if ($timelineUnit === 'speech') {
		$itemGroup = $itemTime;
	} elseif ($timelineUnit === 'hour') {
		$itemGroup = substr($itemTime, 0, 2).':00';
	} elseif ($timelineUnit === 'topic') {
		$itemGroup = $mediaItem["attributes"]["title"] ?? '';
	} else {
		$itemGroup = $formattedDate;
	}
	$mediaItemOptions["classes"] = '';
	$mediaItemOptions["dataAttrs"] = [
		"date" => optvFormatDate($mediaItem["attributes"]["dateStart"], "Y-m-d"),
		"group" => $itemGroup,
	];
	if ($timelineUnit === 'topic') {
		$mediaItemOptions["dataAttrs"]["time"] = $itemTime;
	}
}

include 'media-item.php';
