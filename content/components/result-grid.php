<?php
// NOTE: direct-access AJAX endpoint (fetched by media-results.js as
// /content/components/result-grid.php) — must NOT have the OPTV guard; it
// bootstraps config/session itself below.
require_once(__DIR__ . "/../../bootstrap.php"); // session, config, headers, i18n, view globals

include_once(__DIR__ . '/../../modules/utilities/auth.php');

$auth = auth($_SESSION["userdata"]["id"] ?? null, "requestPage", "results");

if ($auth["meta"]["requestStatus"] != "success") {
    echo "Not authorized";
} else {

require_once(__DIR__.'/../../modules/utilities/entities.php');
require_once(__DIR__.'/../../modules/entities/media.php');
require_once(__DIR__."/../../modules/search/bootstrap.php");
require_once(__DIR__."/../../api/v1/api.php");



// Show home intro hint only when explicitly requested and no valid search criteria present
$shouldShowHome = isset($_REQUEST["showHome"]) && $_REQUEST["showHome"] == 1;
$hasValidSearchCriteria = isset($_REQUEST["q"]) || isset($_REQUEST["personID"]) || isset($_REQUEST["organisationID"]) || isset($_REQUEST["documentID"]) || isset($_REQUEST["termID"]) || isset($_REQUEST["sessionID"]) || isset($_REQUEST["agendaItemID"]) || isset($_REQUEST["electoralPeriodID"]);

if ($shouldShowHome && !$hasValidSearchCriteria) {
    include_once(optvIncludeCustom(realpath(__DIR__ . '/home.php'), false));
} else if (!isset($_REQUEST["a"]) || count($_REQUEST) < 2) {
    // Fallback for malformed requests
    echo "Invalid request";
} else {

	// How the speeches are laid out: the card grid, a list with one row per
	// speech, or a timeline, the cards as stacks along a time axis
	// (content/client/js/media-timeline.js). The view travels in the query like
	// the sort does; the toggle in the summary row below switches it.
	$resultView = in_array($_REQUEST["view"] ?? '', ['list', 'timeline'], true) ? $_REQUEST["view"] : 'grid';

	// A timeline is ordered by time: any other sort becomes newest first.
	if ($resultView === 'timeline' && !preg_match('/^(date|topic)-(asc|desc)$/', (string)($_REQUEST["sort"] ?? ''))) {
		$_REQUEST["sort"] = 'date-desc';
	}

	// What a group of the timeline is: a sitting day ('day') or, when sorting
	// by topic, an agenda item, named with the time it began ('topic'). A
	// session and an agenda item lie within a day or two, where the day says
	// nothing: the speeches of one agenda item each stand at their start time
	// ('speech'), and those of one session sorted by date are grouped by the
	// hour ('hour').
	$timelineScoped = fn ($name) => is_string($_REQUEST[$name] ?? null) && $_REQUEST[$name] !== '';
	$timelineUnit = 'day';
	if ($resultView === 'timeline') {
		if ($timelineScoped("agendaItemID")) {
			$timelineUnit = 'speech';
		} elseif ($timelineScoped("sessionID") && strpos($_REQUEST["sort"], 'date') === 0) {
			$timelineUnit = 'hour';
		} elseif (strpos($_REQUEST["sort"], 'topic') === 0) {
			$timelineUnit = 'topic';
		}
	}

	// The timeline fetches its further pages as bare cards.
	$itemsOnly = !empty($_REQUEST["itemsOnly"]);

	$parameter = $_REQUEST;
	$parameter["action"] = "search";
	$parameter["itemType"] = "media";
	$result = apiV1($parameter);

	// Search service (OpenSearch) unavailable — show a "temporarily
	// unavailable" notice rather than the empty "no speeches found" message,
	// so users can tell an outage (often heavy load) apart from a real 0-hit
	// query. mediaSearch() returns requestStatus=error in this case.
	if (($result["meta"]["requestStatus"] ?? null) === "error") {
		if ($itemsOnly) {
			http_response_code(503);
			return;
		}
		?>
		<div class="filterSummary row">
			<div class="col alert alert-warning"><?= L::messageServiceSearchUnavailable(); ?></div>
		</div>
		<?php
		return;
	}

	$result_items = $result["data"];

	$totalResults = $result["meta"]["results"]["total"];
	$totalHits = $result["meta"]["results"]["totalHits"] ?? 0;
	
	$totalResultString = $totalResults;

	if ($totalResults >= 10000 ) {
		$totalResultString = "> ".$totalResults;
	}

	$findsString = '';
	if (isset($_REQUEST["q"]) && !empty($_REQUEST["q"])) {
		if ($totalHits > 0) {
			$findsString = str_replace(
				['{hits}', '{speeches}'],
				['<strong>'.$totalHits.'</strong>', '<strong>'.$totalResultString.'</strong>'],
				L::hitsInSpeeches()
			);
		} else {
			$findsString = '<strong>'.$totalResultString.'</strong> '.L::speechesFound();
		}
	} else {
		$findsString = '<strong>'.$totalResultString.'</strong> '.L::speechesFound();
	}

// ELSE FINISHES AT END OF FILE
//echo "<pre style='color:#FFF'>";
//print_r($result);

if ($totalResults != 0) {
	if (!$itemsOnly) {
	// Build the RSS feed href for the current search/filter state (server-side,
	// so it always matches the active query without extra JS).
	$rssParams = filterAllowedSearchParams($_REQUEST, 'media');
	unset($rssParams['limit'], $rssParams['page'], $rssParams['sort'], $rssParams['format'],
	      $rssParams['a'], $rssParams['feedType'], $rssParams['includeAll'], $rssParams['public'],
	      $rssParams['queryOnly'], $rssParams['paginationMode'], $rssParams['showHome']);

	// Prefer the pretty per-entity feed URL (/feed/person/Q567) when the list is
	// scoped to exactly one entity and its context matches that entity feed's
	// default — otherwise fall back to the search-style URL so the feed reflects
	// the exact query (e.g. NER / proceedingsReference contexts).
	$rssHref = null;
	$entityFeedMap = [
		'personID'       => ['type' => 'person',       'defaultContext' => 'main-speaker'],
		'organisationID' => ['type' => 'organisation', 'defaultContext' => ''],
		'termID'         => ['type' => 'term',         'defaultContext' => ''],
		'documentID'     => ['type' => 'document',     'defaultContext' => ''],
		'sessionID'      => ['type' => 'session',      'defaultContext' => ''],
		'agendaItemID'   => ['type' => 'agendaItem',   'defaultContext' => ''],
	];
	$nonContextParams = $rssParams;
	unset($nonContextParams['context']);
	$entityKeys = array_values(array_intersect(array_keys($nonContextParams), array_keys($entityFeedMap)));
	if (count($nonContextParams) === 1 && count($entityKeys) === 1) {
		$eKey = $entityKeys[0];
		$eVal = $rssParams[$eKey];
		$ctx  = $rssParams['context'] ?? $entityFeedMap[$eKey]['defaultContext'];
		if (!is_array($eVal) && $ctx === $entityFeedMap[$eKey]['defaultContext']) {
			$feedType = $entityFeedMap[$eKey]['type'];
			$feedId   = (string) $eVal;
			// agendaItem IDs are stored numeric; prefix with the parliament for the
			// canonical pretty URL (e.g. 9955 -> DE-9955), matching the page route.
			if ($feedType === 'agendaItem' && strpos($feedId, '-') === false && !empty($result["data"][0]["attributes"]["parliament"])) {
				$feedId = $result["data"][0]["attributes"]["parliament"] . '-' . $feedId;
			}
			$rssHref = $config["dir"]["root"] . '/feed/' . $feedType . '/' . rawurlencode($feedId);
		}
	}
	if ($rssHref === null) {
		$rssQuery = empty($rssParams) ? '' : '?' . preg_replace('/%5B\d+%5D=/i', '%5B%5D=', http_build_query($rssParams));
		$rssHref  = $config["dir"]["root"] . ($rssQuery !== '' ? '/feed/search' . $rssQuery : '/feed/media');
	}

	// IIIF Collection for the current result set (the IIIF counterpart to the RSS
	// link). IIIF has no pretty per-entity form, so always use the search-collection
	// endpoint, built from the same filter params as the RSS href.
	$iiifQuery = empty($rssParams) ? '' : '?' . preg_replace('/%5B\d+%5D=/i', '%5B%5D=', http_build_query($rssParams));
	$iiifHref  = $config["dir"]["api"] . '/iiif/search' . $iiifQuery;
?>
	<div class="filterSummary row">
		<?php /* What was found takes the room it needs and the controls the rest of the row; on narrower screens the controls have a row of their own */ ?>
		<div class="col-12 col-lg-auto mb-3 mb-lg-0 px-0 px-sm-2"><label class="col-form-label px-0 me-0 me-sm-1 col-12 col-sm-auto text-center text-sm-left"><?= $findsString ?></label>
			<button type="button" id="play-submit" class="btn btn-sm btn-outline-primary rounded-pill col-12 col-sm-auto"><?= L::autoplayAll(); ?><span class="icon-play-1"></span></button>
		</div>
		<?php /* The controls of the list: its views, its order and what can be done with it. They stand in one row, each a unit that keeps together, and go on in the next row where the row is too narrow (.resultControls) */ ?>
		<div class="resultControls col-12 col-lg pr-0 pr-sm-2">
			<div class="viewToggle" role="group" aria-label="<?= hAttr(L::view()) ?>">
<?php
			foreach ([
				'grid'     => ['icon-th-large', L::viewGrid()],
				'list'     => ['icon-th-list', L::viewList()],
				'timeline' => ['icon-coverflow', L::viewTimeline()],
			] as $viewName => [$viewIcon, $viewLabel]) {
				$viewActive = $viewName === $resultView;
?>
				<button type="button"<?= $viewActive ? ' class="active"' : '' ?> data-view="<?= hAttr($viewName) ?>" title="<?= hAttr($viewLabel) ?>" aria-pressed="<?= $viewActive ? 'true' : 'false' ?>"><span class="<?= hAttr($viewIcon) ?>" aria-hidden="true"></span><span class="viewToggleLabel"><?= h($viewLabel) ?></span></button>
<?php
			}
?>
			</div>
			<div class="sortControl">
			<label class="col-form-label" for="sort"><?= L::sortBy(); ?></label>
			<select style="width: auto;" class="form-select form-select-sm" id="sort" name="sort">
<?php
				// The timeline is ordered by time, so it offers the date and topic sorts only.
				$sortOptions = [
					'relevance'     => L::relevance(),
					'topic-asc'     => L::topic().' ('.L::sortByAsc().')',
					'topic-desc'    => L::topic().' ('.L::sortByDesc().')',
					'date-asc'      => L::date().' ('.L::sortByAsc().')',
					'date-desc'     => L::date().' ('.L::sortByDesc().')',
					'duration-asc'  => L::duration().' ('.L::sortByDurationAsc().')',
					'duration-desc' => L::duration().' ('.L::sortByDurationDesc().')',
				];
				if ($resultView === 'timeline') {
					unset($sortOptions['relevance'], $sortOptions['duration-asc'], $sortOptions['duration-desc']);
				}
				$currentSort = isset($sortOptions[$_REQUEST["sort"] ?? '']) ? $_REQUEST["sort"] : 'relevance';
				foreach ($sortOptions as $sortValue => $sortLabel) {
					echo '<option value="'.hAttr($sortValue).'"'.($sortValue === $currentSort ? ' selected' : '').'>'.$sortLabel.'</option>';
				}
?>
			</select>
			</div>
			<div class="resultActionButtons">
				<a href="<?= hAttr($rssHref) ?>" id="searchRssFeedLink" class="btn btn-sm btn-outline-primary rss-feed-link" title="<?= hAttr(L::feedRssLinkTitle()) ?>" target="_blank">RSS<span class="icon-rss ms-1" aria-hidden="true"></span></a>
				<!-- <a href="<?= hAttr($iiifHref) ?>" id="searchIiifCollectionLink" class="btn btn-sm btn-outline-primary ms-2 mt-2 mt-md-0 align-middle" title="<?= hAttr(L::iiifCollectionLinkTitle()) ?>" target="_blank">IIIF<span class="icon-data-structured ms-1" aria-hidden="true"></span></a> -->
<?php
			// Snapshot entity labels (+ faction/colour) for a criteria set, so lists
			// and chips render names instead of raw IDs. Entity tokens may carry a
			// "~role" suffix — resolve by the bare id. Shared by the alert and the
			// live-playlist buttons below, both of which persist the snapshot.
			$optvResolveCriteriaLabels = function ($criteria) {
				$labels = [];
				$resolve = function ($type, $ids) use (&$labels) {
					foreach ((array)$ids as $token) {
						$id = strtok((string)$token, "~");
						if ($id === "" || isset($labels[$id])) { continue; }
						$r = apiV1(["action" => "getItem", "itemType" => $type, "id" => $id]);
						$d = $r["data"] ?? null;
						if (!$d) { continue; }
						$entry = ["label" => $d["attributes"]["label"] ?? $id];
						if ($type === "person") {
							$entry["type"] = $d["attributes"]["type"] ?? null; // subtype: memberOfParliament / person
							if (!empty($d["relationships"]["faction"]["data"])) {
								$entry["faction"] = $d["relationships"]["faction"]["data"]["id"];
								$entry["factionLabel"] = $d["relationships"]["faction"]["data"]["attributes"]["label"] ?? "";
							}
						}
						if ($type === "organisation" && !empty($d["attributes"]["color"])) {
							$entry["color"] = $d["attributes"]["color"];
						}
						$labels[$id] = $entry;
					}
				};
				$resolve("person", $criteria["personID"] ?? []);
				$resolve("organisation", $criteria["organisationID"] ?? []);
				$resolve("organisation", $criteria["factionID"] ?? []);
				$resolve("term", $criteria["termID"] ?? []);
				$resolve("document", $criteria["documentID"] ?? []);

				return $labels;
			};

			// "Save as alert" — logged-in only. Reuses the same criteria as the RSS
			// link ($rssParams), so it appears on search and entity pages alike (the
			// grid is AJAX-fetched into both). The alert API normalizes the criteria.
			if (!empty($_SESSION["login"]) && !empty($config["allow"]["notifications"])) {
				$alertCriteria = array_filter([
					"personID"          => $rssParams["personID"] ?? null,
					"organisationID"    => $rssParams["organisationID"] ?? null,
					"factionID"         => $rssParams["factionID"] ?? null,
					"termID"            => $rssParams["termID"] ?? null,
					"documentID"        => $rssParams["documentID"] ?? null,
					"q"                 => $rssParams["q"] ?? null,
					"electoralPeriodID" => $rssParams["electoralPeriodID"] ?? null,
					"context"           => $rssParams["context"] ?? null,
					"parliament"        => $rssParams["parliament"] ?? null,
				], function ($v) { return $v !== null && $v !== ""; });
				$hasAlertCriteria = isset($alertCriteria["personID"]) || isset($alertCriteria["organisationID"])
					|| isset($alertCriteria["factionID"]) || isset($alertCriteria["termID"])
					|| isset($alertCriteria["documentID"]) || isset($alertCriteria["q"]);
				if ($hasAlertCriteria) {
					$alertLabels = $optvResolveCriteriaLabels($alertCriteria);
					if (!empty($alertLabels)) {
						$alertCriteria["_labels"] = $alertLabels;
					}
				}
				if ($hasAlertCriteria):
?>
				<button type="button" id="saveAsAlertButton" class="btn btn-sm btn-outline-primary" data-criteria="<?= hAttr(json_encode($alertCriteria, JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE)) ?>" title="<?= hAttr(L::alertSaveAsAlert()) ?>"><span class="saveAsAlertLabel"><?= L::alertSaveAsAlert() ?></span><span class="icon-bell-fill ms-1" aria-hidden="true"></span></button>
<?php
				endif;
			}

			// "Save results as playlist" — either a snapshot of the current result
			// set (each speech with its hits as segments) or a live playlist that
			// re-runs this query on every play. Same criteria as the RSS/alert
			// links, carrying the label snapshot so a live playlist's criteria
			// render as names rather than Q-ids.
			if (!empty($_SESSION["login"]) && !empty($config["allow"]["playlists"])) {
				$playlistCriteria = $rssParams;
				$playlistLabels = $optvResolveCriteriaLabels($playlistCriteria);
				if (!empty($playlistLabels)) {
					$playlistCriteria["_labels"] = $playlistLabels;
				}
?>
				<div class="dropdown">
					<button type="button" id="saveAsPlaylistButton" class="btn btn-sm btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" data-criteria="<?= hAttr(json_encode($playlistCriteria, JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE)) ?>" title="<?= hAttr(L::playlistSaveResults()) ?>"><span class="saveAsPlaylistLabel"><?= L::playlistSaveResults() ?></span><span class="icon-list-numbered ms-1" aria-hidden="true"></span></button>
					<ul class="dropdown-menu dropdown-menu-end">
						<li><button type="button" class="dropdown-item savePlaylistSnapshot"><?= L::playlistSaveResults() ?></button></li>
						<li><button type="button" class="dropdown-item savePlaylistLive" title="<?= hAttr(L::playlistTypeLiveHint()) ?>"><?= L::playlistSaveResultsLive() ?></button></li>
					</ul>
				</div>
<?php
			}
?>
			</div>
		</div>
	</div>
<?php
	if ($resultView === 'list') {
?>
	<div class="resultList listView">
		<div class="resultListHead" aria-hidden="true">
			<span></span>
			<span><?= L::date(); ?></span>
			<span><?= L::contextmainSpeaker(); ?></span>
			<span><?= L::agendaItem(); ?></span>
			<span><?= L::duration(); ?></span>
			<span class="icon-search"></span>
		</div>
<?php
	} elseif ($resultView === 'timeline') {
		// The cards of the first page; media-timeline.js takes them from here,
		// places them along the axis and fetches the pages after it. data-order
		// says which end of the timeline the result list starts at, data-unit
		// what a group is ($timelineUnit).
		$timelinePageSize = $config["display"]["speechesPerPage"];
		if (isset($_REQUEST["limit"]) && is_numeric($_REQUEST["limit"]) && intval($_REQUEST["limit"]) > 0) {
			$timelinePageSize = intval($_REQUEST["limit"]);
		}
		$timelinePages = min((int)ceil($totalResults / $timelinePageSize), max(1, (int)floor(OPTV_SEARCH_MAX_RESULT_WINDOW / $timelinePageSize)));
?>
	<div class="speechTimeline" data-pages="<?= hAttr($timelinePages) ?>" data-order="<?= substr($_REQUEST["sort"], -4) === 'desc' ? 'desc' : 'asc' ?>" data-unit="<?= hAttr($timelineUnit) ?>" data-label="<?= hAttr(L::viewTimeline()) ?>">
<?php
	} else {
?>
	<div class="resultList row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 row-cols-xl-5">
<?php
	}
	} // !$itemsOnly
?>
		<?php
		$paramStr = "";
		$allowedParams = filterAllowedSearchParams($_REQUEST, 'media');

		$sortFactor = null;
		$currentDate = null;
		$currentAgendaItem = null;
		if (isset($_REQUEST["sort"]) && strlen($_REQUEST["sort"]) > 3) {
			if (strpos($_REQUEST["sort"], 'date') !== false) {
				$sortFactor = 'date';
			} elseif (strpos($_REQUEST["sort"], 'duration') !== false) {
				$sortFactor = 'duration';
			} else {
				$sortFactor = 'topic';
			}
		}
		
		foreach($result_items as $result_item) {

			// The flat view-model the card renders from — the same one the
			// playlist page and the player's queue are built out of, so all
			// three display a speech identically.
			$mediaItem = mediaQueueNode($result_item);

			$formattedDate = optvFormatDate($mediaItem["attributes"]["dateStart"], "d.m.Y");

			if ($resultView !== 'grid') {
				// The list has a column for the agenda item and the timeline
				// names it on its axis, so neither gets the dividers.
			} elseif ($sortFactor == 'topic' && $mediaItem["attributes"]["title"] != $currentAgendaItem) {
				// The day and, behind a clock, the time the first speech below the divider began
				echo '<div class="sortDivider"><b>'.h($formattedDate).' <span class="icon-clock-1" aria-hidden="true"></span>'.h(optvFormatDate($mediaItem["attributes"]["dateStart"], "H:i")).' - '.h($mediaItem["attributes"]["title"]).'</b><span class="icon-down" style="font-size: 0.9em;"></span></div>';
				$currentAgendaItem = $mediaItem["attributes"]["title"];
			} elseif ($sortFactor == 'date' && $formattedDate != $currentDate) {
				//echo '<div class="sortDivider"><b>'.$formattedDate.'</b><span class="icon-down" style="font-size: 0.9em;"></span></div>';
				$currentDate = $formattedDate;
			} elseif ($sortFactor == 'duration') {
				// No divider needed for duration sorting as items are already sorted by duration
			}

			$highlightedName = $mediaItem["attributes"]["speaker"] ?? '';
			if (isset($_REQUEST['person']) && strlen($_REQUEST['person']) > 1) {
				// Escape user input before using in HTML, then apply highlighting safely
				$searchTerm = h($_REQUEST['person']);
				$highlightedName = str_replace($searchTerm, '<em>'.$searchTerm.'</em>', h($highlightedName));
			} else {
				$highlightedName = h($highlightedName);
			}

			include 'result-grid-item.php';
		}

		if ($itemsOnly) {
			return;
		}
		?>
	</div>
    <?php
    //print_r($result);
    ?>
    <script type="text/javascript">
        <?php

            if (!isset($filterableFactions)) {
                $factions = apiV1(array("action" => "search", "itemType" => "organisations", "type" => "faction", "filterable" => 1));
                $filterableFactions = [];
                foreach ($factions["data"] as $faction) {
                    $filterableFactions[] = $faction["id"];
                }
            }

        $result["meta"]["attributes"]["resultsPerFaction"] = array_filter(
            $result["meta"]["attributes"]["resultsPerFaction"],
            fn ($k) => in_array($k, $filterableFactions),
            ARRAY_FILTER_USE_KEY
        );

        ?>
        resultsAttributes = <?= json_encode($result["meta"]["attributes"], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT | JSON_HEX_APOS) ?>

    </script>
	<?php 
	// The timeline has no pages: it grows as it is scrolled.
	if ($resultView !== 'timeline') {
		include_once('result-pagination.php');
	}
} elseif (!$itemsOnly) {
	?>
	<div class="filterSummary row">
		<div class="col alert alert-info"><?= L::noRelevant(); ?> <?= L::speechesFound(); ?></div>
	</div>

<?php 
}
}
}
?>