<?php
/**
 * The structure around an electoral period, a session and an agenda item.
 *
 * The three structural types form one chain: an electoral period holds sessions, a session holds agenda items, an agenda item holds speeches. Their pages show that chain, which the API nodes only carry in part: what stands before and after an item, what it holds, when it took place and how many speeches it has. The functions here load exactly that for one page and leave the API nodes as they are.
 *
 * Every function returns flat "structure nodes", the input of content/components/structure-item.php (compact) and content/components/structure-item-large.php (large):
 *
 * ```
 * electoralPeriod  [ 'type', 'id', 'href', 'number', 'parliamentLabel', 'dateStart', 'dateEnd', 'sessionCount', 'speechCount' ]
 * session          [ 'type', 'id', 'href', 'number', 'dateStart', 'dateEnd', 'agendaItemCount', 'speechCount', 'agendaTitles' => [ … ] ]
 * agendaItem       [ 'type', 'id', 'href', 'title', 'officialTitle', 'dateStart', 'dateEnd', 'speechCount', 'speakers' => [ … ] ]
 * ```
 *
 * The times of an agenda item are those of its first and last public speech, and its place in the session follows from them: the order column of the agenda items is not filled. Only public speeches are counted.
 */

require_once(__DIR__ . "/errors.php");
require_once(__DIR__ . "/preview.php");
require_once(__DIR__ . "/media.php"); // mediaResolveChairRole()
require_once(__DIR__ . "/../../config.php");
require_once(__DIR__ . "/../utilities/functions.php"); // optvParseStringId()
require_once(__DIR__ . "/../utilities/safemysql.class.php");
require_once(__DIR__ . "/../database/connections.php"); // optvDbConnection()

/** Annotation contexts that name whoever chairs the sitting while a speech is held. */
const OPTV_STRUCTURE_CHAIR_CONTEXTS = ['president', 'vice-president', 'interim-president'];

/**
 * An electoral period with its neighbours and its sessions.
 *
 * @param string $id ElectoralPeriodID, e.g. "DE-021".
 * @return array|null [ 'previous' => node|null, 'next' => node|null, 'sessionCount', 'speechCount', 'sessions' => [ session node, … ] ] with the newest session first, or null when there is no such electoral period.
 * @throws OptvInvalidIdException|OptvEntityException
 */
function electoralPeriodGetStructure($id)
{
    global $config;

    $idInfo = optvParseStringId($id);
    if (!$idInfo || $idInfo["type"] !== "electoralPeriod") {
        throw new OptvInvalidIdException("Could not parse electoral period id.");
    }

    $parliament = structureParliamentOf($id);
    $dbp = structureOpenParliament($parliament);
    $tbl = $config["parliament"][$parliament]["sql"]["tbl"];

    $periods = $dbp->getAll("SELECT * FROM ?n ORDER BY ElectoralPeriodNumber", $tbl["ElectoralPeriod"]);
    $position = array_search($id, array_column($periods, "ElectoralPeriodID"), true);
    if ($position === false) {
        return null;
    }

    $sessionRows = array_reverse(structureLoadSessions($dbp, $tbl, $id));
    $agendaItems = structureLoadAgendaItems($dbp, $tbl, array_column($sessionRows, "SessionID"));

    $sessions = [];
    $speechCount = 0;
    foreach ($sessionRows as $sessionRow) {
        $session = structureBuildSessionNode($sessionRow, $agendaItems[$sessionRow["SessionID"]] ?? []);
        $speechCount += $session["speechCount"];
        $sessions[] = $session;
    }

    $buildPeriod = function ($row) use ($parliament) {
        return $row ? structureBuildElectoralPeriodNode($row, $parliament) : null;
    };

    return [
        "previous" => $buildPeriod($periods[$position - 1] ?? null),
        "next" => $buildPeriod($periods[$position + 1] ?? null),
        "sessionCount" => count($sessions),
        "speechCount" => $speechCount,
        "sessions" => $sessions,
    ];
}

/**
 * A session with its neighbours in the electoral period and its agenda items.
 *
 * @param string $id SessionID, e.g. "DE-0200172".
 * @return array|null [ 'previous' => node|null, 'next' => node|null, 'agendaItemCount', 'speechCount', 'agendaItems' => [ agenda item node with 'speakers', … ] ] in the order of the sitting, or null when there is no such session.
 * @throws OptvInvalidIdException|OptvEntityException
 */
function sessionGetStructure($id)
{
    global $config;

    $idInfo = optvParseStringId($id);
    if (!$idInfo || $idInfo["type"] !== "session") {
        throw new OptvInvalidIdException("Could not parse session id.");
    }

    $parliament = structureParliamentOf($id);
    $dbp = structureOpenParliament($parliament);
    $tbl = $config["parliament"][$parliament]["sql"]["tbl"];

    $row = $dbp->getRow("SELECT * FROM ?n WHERE SessionID=?s", $tbl["Session"], $id);
    if (!$row) {
        return null;
    }

    // The neighbours are the sessions before and after this one in its electoral period.
    $siblings = structureLoadSessions($dbp, $tbl, $row["SessionElectoralPeriodID"]);
    $position = array_search($id, array_column($siblings, "SessionID"), true);
    $previous = ($position !== false) ? ($siblings[$position - 1] ?? null) : null;
    $next = ($position !== false) ? ($siblings[$position + 1] ?? null) : null;

    $agendaItems = structureLoadAgendaItems($dbp, $tbl, [$id])[$id] ?? [];
    $speakers = structureLoadSpeakers($dbp, $tbl, array_column($agendaItems, "AgendaItemID"));

    $nodes = [];
    $speechCount = 0;
    foreach ($agendaItems as $agendaItem) {
        $node = structureBuildAgendaItemNode($agendaItem, $parliament);
        $node["speakers"] = $speakers[$agendaItem["AgendaItemID"]] ?? [];
        $speechCount += $node["speechCount"];
        $nodes[] = $node;
    }

    return [
        "previous" => $previous ? structureBuildSessionNode($previous) : null,
        "next" => $next ? structureBuildSessionNode($next) : null,
        "agendaItemCount" => count($nodes),
        "speechCount" => $speechCount,
        "agendaItems" => $nodes,
    ];
}

/**
 * An agenda item with its times and its neighbours in the session.
 *
 * @param string $id AgendaItemID, e.g. "DE-4711".
 * @return array|null [ 'previous' => node|null, 'next' => node|null, 'item' => agenda item node ], or null when there is no such agenda item.
 * @throws OptvInvalidIdException|OptvEntityException
 */
function agendaItemGetStructure($id)
{
    global $config;

    $parliament = structureParliamentOf($id);
    $numericID = (int) substr(strrchr((string) $id, "-"), 1);
    if ($numericID <= 0) {
        throw new OptvInvalidIdException("Could not parse agenda item id.");
    }

    $dbp = structureOpenParliament($parliament);
    $tbl = $config["parliament"][$parliament]["sql"]["tbl"];

    $sessionID = $dbp->getOne("SELECT AgendaItemSessionID FROM ?n WHERE AgendaItemID=?i", $tbl["AgendaItem"], $numericID);
    if (!$sessionID) {
        return null;
    }

    $agendaItems = structureLoadAgendaItems($dbp, $tbl, [$sessionID])[$sessionID] ?? [];
    $position = array_search($numericID, array_map('intval', array_column($agendaItems, "AgendaItemID")), true);
    if ($position === false) {
        return null;
    }

    $build = function ($row) use ($parliament) {
        return $row ? structureBuildAgendaItemNode($row, $parliament) : null;
    };

    return [
        "previous" => $build($agendaItems[$position - 1] ?? null),
        "next" => $build($agendaItems[$position + 1] ?? null),
        "item" => $build($agendaItems[$position]),
    ];
}

/**
 * The parliament an id belongs to.
 *
 * @throws OptvInvalidIdException When the id names no configured parliament.
 */
function structureParliamentOf($id)
{
    global $config;

    $parliament = strstr((string) $id, "-", true);
    if (!$parliament || !isset($config["parliament"][$parliament])) {
        throw new OptvInvalidIdException("Unknown parliament in id {$id}.", "parliament");
    }

    return $parliament;
}

/**
 * @throws OptvEntityException When the parliament database cannot be reached.
 */
function structureOpenParliament($parliament)
{
    try {
        return optvDbConnection('parliament', $parliament);
    } catch (OptvDbException $e) {
        throw new OptvEntityException("Parliament database unavailable.", "parliament");
    }
}

/**
 * The sessions of an electoral period, oldest first.
 *
 * By day and, within a day, by number. The number alone does not give the order: a sitting outside the regular count (a commemoration) carries a number far above the ones around it. A session whose date cannot be read stands before the dated ones, by its number.
 */
function structureLoadSessions($dbp, array $tbl, $electoralPeriodID)
{
    $rows = $dbp->getAll("SELECT * FROM ?n WHERE SessionElectoralPeriodID=?s", $tbl["Session"], $electoralPeriodID);

    $day = function ($row) {
        return preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $row["SessionDateStart"], $match) ? $match[0] : '';
    };
    usort($rows, function ($a, $b) use ($day) {
        return [$day($a), (int) $a["SessionNumber"]] <=> [$day($b), (int) $b["SessionNumber"]];
    });

    return $rows;
}

/**
 * The agenda items of a set of sessions, each with the count and the times of its public speeches.
 *
 * @return array [ SessionID => [ agenda item row + SpeechCount, TimeStart, TimeEnd, … ] ], every list in the order of the sitting.
 */
function structureLoadAgendaItems($dbp, array $tbl, array $sessionIDs)
{
    if (empty($sessionIDs)) {
        return [];
    }

    $rows = $dbp->getAll("SELECT * FROM ?n WHERE AgendaItemSessionID IN (?a)", $tbl["AgendaItem"], $sessionIDs);
    if (empty($rows)) {
        return [];
    }

    $stats = $dbp->getInd("MediaAgendaItemID",
        "SELECT MediaAgendaItemID, COUNT(*) AS SpeechCount, MIN(MediaDateStart) AS TimeStart, MAX(MediaDateEnd) AS TimeEnd
         FROM ?n WHERE MediaPublic=1 AND MediaAgendaItemID IN (?a) GROUP BY MediaAgendaItemID",
        $tbl["Media"], array_column($rows, "AgendaItemID"));

    $bySession = [];
    foreach ($rows as $row) {
        $stat = $stats[$row["AgendaItemID"]] ?? [];
        $row["SpeechCount"] = (int) ($stat["SpeechCount"] ?? 0);
        $row["TimeStart"] = $stat["TimeStart"] ?? null;
        $row["TimeEnd"] = $stat["TimeEnd"] ?? null;
        $bySession[$row["AgendaItemSessionID"]][] = $row;
    }

    foreach ($bySession as &$items) {
        usort($items, function ($a, $b) {
            // By the time the first speech began. An agenda item without speeches has no time and keeps the place its id gives it, behind the ones that have.
            if ($a["TimeStart"] !== $b["TimeStart"] && $a["TimeStart"] !== null && $b["TimeStart"] !== null) {
                return strcmp($a["TimeStart"], $b["TimeStart"]);
            }
            if (($a["TimeStart"] === null) !== ($b["TimeStart"] === null)) {
                return $a["TimeStart"] === null ? 1 : -1;
            }
            return (int) $a["AgendaItemID"] <=> (int) $b["AgendaItemID"];
        });
    }
    unset($items);

    return $bySession;
}

/**
 * Who spoke on each agenda item, in the order of the speeches.
 *
 * A person appears once per agenda item. Whoever chairs the sitting opens and closes every agenda item, so the chair is left out wherever anyone else spoke. The faction is the one the speech was held for, not the one the person belongs to today.
 *
 * A speaker who is listed and chairs the sitting carries the office in `chair` ("president", "vice-president", "interim-president"). That is the case where nobody else spoke on the item, and where the speeches of the others have no transcript to name the chair. The office is taken as mediaMainSpeakerChair() takes it: from the role on the main-speaker annotation of an item the person holds, unless the transcript of that item has a main speaker's text, and otherwise from the context in which the transcripts of the other speeches name the person.
 *
 * @return array [ AgendaItemID => [ [ 'id', 'label', 'faction' => [ 'id', 'label' ] | null, 'chair' => string | null ], … ] ]
 */
function structureLoadSpeakers($dbp, array $tbl, array $agendaItemIDs)
{
    if (empty($agendaItemIDs)) {
        return [];
    }

    // Two queries, not one join: asked for both tables at once, the database reads all annotations of the contexts first and takes about a second for one session. The speeches come from one pass over the media table, their annotations from the index on the speech.
    $speeches = [];   // MediaID => [ item, person, faction ], in the order of the speeches
    $mediaRows = $dbp->getAll("SELECT MediaID, MediaAgendaItemID FROM ?n WHERE MediaPublic=1 AND MediaAgendaItemID IN (?a) ORDER BY MediaDateStart, MediaID",
        $tbl["Media"], $agendaItemIDs);
    foreach ($mediaRows as $mediaRow) {
        $speeches[$mediaRow["MediaID"]] = ["item" => $mediaRow["MediaAgendaItemID"], "person" => null, "faction" => null, "chair" => null];
    }
    if (empty($speeches)) {
        return [];
    }

    $rows = $dbp->getAll("SELECT AnnotationMediaID, AnnotationContext, AnnotationResourceID, AnnotationAdditionalInformation FROM ?n WHERE AnnotationMediaID IN (?a) AND AnnotationContext IN (?a)",
        $tbl["Annotation"], array_keys($speeches),
        array_merge(['main-speaker', 'main-speaker-faction'], OPTV_STRUCTURE_CHAIR_CONTEXTS));

    $chairs = [];     // AgendaItemID => [ PersonID => office ]
    foreach ($rows as $row) {
        $mediaID = $row["AnnotationMediaID"];
        if ($row["AnnotationContext"] === 'main-speaker') {
            $speeches[$mediaID]["person"] = $row["AnnotationResourceID"];
            $information = json_decode((string)$row["AnnotationAdditionalInformation"], true);
            $speeches[$mediaID]["chair"] = mediaResolveChairRole(is_array($information) ? ($information["role"] ?? null) : null);
        } elseif ($row["AnnotationContext"] === 'main-speaker-faction') {
            $speeches[$mediaID]["faction"] = $row["AnnotationResourceID"];
        } else {
            $chairs[$speeches[$mediaID]["item"]][$row["AnnotationResourceID"]] = $row["AnnotationContext"];
        }
    }

    // The role says who holds the office, the transcript whether the item is the chair's: one with a main speaker's text is a speech the person held as a member.
    $chairItems = array_keys(array_filter($speeches, function ($speech) { return $speech["chair"] !== null; }));
    if (!empty($chairItems)) {
        $heldAsMember = $dbp->getCol("SELECT DISTINCT TextMediaID FROM ?n WHERE TextMediaID IN (?a) AND TextBody LIKE ?s",
            $tbl["Text"], $chairItems, '%"speakerstatus":"main-speaker"%');
        foreach ($heldAsMember as $mediaID) {
            $speeches[$mediaID]["chair"] = null;
        }
    }

    $people = [];
    $factions = [];
    foreach ($speeches as $speech) {
        if ($speech["person"]) {
            $people[$speech["person"]] = true;
        }
        if ($speech["faction"]) {
            $factions[$speech["faction"]] = true;
        }
    }
    $previews = entityBuildPreviewNodes([
        'person' => array_keys($people),
        'organisation' => array_keys($factions),
    ]);

    $all = [];        // AgendaItemID => [ PersonID => speaker ]
    foreach ($speeches as $speech) {
        $person = $previews['person|' . $speech["person"]] ?? null;
        if (!$person) {
            continue;
        }
        if (isset($all[$speech["item"]][$person['id']])) {
            // A later item of the same person can be the one that names the office
            $all[$speech["item"]][$person['id']]['chair'] = $all[$speech["item"]][$person['id']]['chair'] ?? $speech["chair"];
            continue;
        }
        $faction = $previews['organisation|' . $speech["faction"]] ?? null;
        $all[$speech["item"]][$person['id']] = [
            'id' => $person['id'],
            'label' => $person['label'],
            'faction' => $faction ? ['id' => $faction['id'], 'label' => $faction['label']] : null,
            'chair' => $speech["chair"] ?? ($chairs[$speech["item"]][$speech["person"]] ?? null),
        ];
    }

    $speakers = [];
    foreach ($all as $agendaItemID => $list) {
        $withoutChair = array_diff_key($list, $chairs[$agendaItemID] ?? []);
        $speakers[$agendaItemID] = array_values($withoutChair ?: $list);
    }

    return $speakers;
}

function structureBuildElectoralPeriodNode(array $row, $parliament)
{
    global $config;

    return [
        'type' => 'electoralPeriod',
        'id' => $row["ElectoralPeriodID"],
        'href' => $config["dir"]["root"] . '/electoralPeriod/' . rawurlencode($row["ElectoralPeriodID"]),
        'number' => (int) $row["ElectoralPeriodNumber"],
        'parliamentLabel' => $config["parliament"][$parliament]["label"],
        'dateStart' => $row["ElectoralPeriodDateStart"],
        'dateEnd' => $row["ElectoralPeriodDateEnd"],
    ];
}

/**
 * @param array $row         A session row.
 * @param array $agendaItems Its agenda items as structureLoadAgendaItems() returns them, when the session is shown with what it holds.
 */
function structureBuildSessionNode(array $row, array $agendaItems = [])
{
    global $config;

    $titles = [];
    $speechCount = 0;
    foreach ($agendaItems as $agendaItem) {
        $speechCount += $agendaItem["SpeechCount"];
        // An agenda item whose official title is its title is a formal step of the sitting (its opening, its end) and names no subject.
        if ($agendaItem["AgendaItemTitle"] !== '' && $agendaItem["AgendaItemTitle"] !== $agendaItem["AgendaItemOfficialTitle"]) {
            $titles[$agendaItem["AgendaItemTitle"]] = true;
        }
    }

    return [
        'type' => 'session',
        'id' => $row["SessionID"],
        'href' => $config["dir"]["root"] . '/session/' . rawurlencode($row["SessionID"]),
        'number' => (int) $row["SessionNumber"],
        'dateStart' => $row["SessionDateStart"],
        'dateEnd' => $row["SessionDateEnd"],
        'agendaItemCount' => count($agendaItems),
        'speechCount' => $speechCount,
        'agendaTitles' => array_map('strval', array_keys($titles)),
    ];
}

/**
 * @param array $row An agenda item row as structureLoadAgendaItems() returns it.
 */
function structureBuildAgendaItemNode(array $row, $parliament)
{
    global $config;

    $id = $parliament . "-" . $row["AgendaItemID"];

    return [
        'type' => 'agendaItem',
        'id' => $id,
        'href' => $config["dir"]["root"] . '/agendaItem/' . rawurlencode($id),
        'title' => $row["AgendaItemTitle"],
        'officialTitle' => $row["AgendaItemOfficialTitle"],
        'dateStart' => $row["TimeStart"],
        'dateEnd' => $row["TimeEnd"],
        'speechCount' => (int) $row["SpeechCount"],
        'speakers' => [],
    ];
}
