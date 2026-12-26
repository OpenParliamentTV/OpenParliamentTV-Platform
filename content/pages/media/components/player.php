<?php

// Dual-mode fragment: included inline by pages/media/page.php (where the web
// bootstrap has already run) and fetched directly by player.js. bootstrap-core
// is the common denominator — it emits nothing, so the direct fetch keeps its
// header-free, session-free behavior while both modes share one config load.
require_once(__DIR__."/../../../../bootstrap-core.php");
require_once(__DIR__."/../../../../modules/i18n/language.php");

require_once(__DIR__."/../../../../modules/media/media.php");
require_once(__DIR__."/../../../../modules/media/bootstrap.php");
require_once(__DIR__."/../../../../modules/utilities/text-array-converters.php");

if (file_exists(__DIR__."/../../../../custom/overriding.functions.php")) {
    require_once(__DIR__."/../../../../custom/overriding.functions.php");
}

ob_start();
include __DIR__ . "/../panel-related.php";
$relatedContentsPanel = ob_get_clean();

?>
<script type="text/javascript">
    <?php
        if (function_exists("overrideVideoSource")) {

            echo 'var videoSource = "'.overrideVideoSource($speech).'";';

        } else {

            echo 'var videoSource = '.json_encode($speech["attributes"]["videoFileURI"], JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE).';';
            
        }
    ?>
    
    playerData = {
    	'title': '',
    	'documents': [],
        'mediaSource': videoSource,
    	'transcriptHTML': <?= json_encode($relatedContentsPanel, JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) ?>,
        'aw_username': null,
        'finds': [
            <?php 
            if (isset($speech['_finds']) && count($speech['_finds']) != 0) {
                $rCnt = 0;
                foreach ($speech['_finds'] as $result) { 
                    if (isset($result['data-start']) && isset($result['data-end'])) {
                        ?>
                            {
                                'start': <?= (float)$result['data-start'] ?>,
                                'end': <?= (float)$result['data-end']-0.3 ?>
                            },
                        <?php 
                    }
                }
            }
            ?>
        ],
        'annotations': <?= json_encode(getFrametrailAnnotations($speech["annotations"]["data"], $speech["relationships"], $speech["attributes"]["videoFileURI"]))?>
    };

    currentMediaID = <?= json_encode($speech['id'], JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) ?>;
    // Read by quote-handler.js when adding a transcript selection to a playlist.
    var playlistParliament = <?= json_encode($speech["attributes"]["parliament"] ?? '', JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) ?>;

</script>
<div class="mediaContainer">
    <div class="playerHeader d-flex flex-column flex-md-row-reverse">
        <div class="playerTitle">
            <div class="speechMeta"><?= h($formattedDate) ?> | <span class="d-none d-sm-inline"><?= h($speech["attributes"]["parliamentLabel"]) ?> <span class="structurePathSeparator" aria-hidden="true">›</span> </span><a href="../electoralPeriod/<?= hAttr($speech["relationships"]["electoralPeriod"]["data"]["id"]) ?>"><span class="icon-type-electoral-period" aria-hidden="true"></span><?= h($speech["relationships"]["electoralPeriod"]['data']['attributes']['number']) ?><span class="d-none d-xl-inline">. <?= L::electoralPeriodShort(); ?></span></a> <span class="structurePathSeparator" aria-hidden="true">›</span> <a href="../session/<?= hAttr($speech["relationships"]["session"]["data"]["id"]) ?>"><span class="icon-type-session" aria-hidden="true"></span><span class="d-none d-xl-inline"><?= L::session(); ?> </span><?= h($speech["relationships"]["session"]['data']['attributes']['number']) ?></a> <span class="structurePathSeparator" aria-hidden="true">›</span> <a href="../agendaItem/<?= hAttr($speech["attributes"]["parliament"]."-".$speech["relationships"]["agendaItem"]["data"]["id"]) ?>"><span class="icon-type-agenda-item" aria-hidden="true"></span><?= h($speech["relationships"]["agendaItem"]["data"]["attributes"]["officialTitle"]) ?></a></div>
            <h3><a href="../person/<?= hAttr($mainSpeaker["id"]) ?>"><?= h($mainSpeaker['attributes']['label']) ?></a><?php 
                if ($mainFaction) {
                ?><a href="../organisation/<?= hAttr($mainFaction["id"]) ?>"><span class="partyIndicator partyIndicatorInline" data-faction="<?= hAttr($mainFaction["id"]) ?>"><?= h($mainFaction["attributes"]["label"]) ?></span></a><?php 
                } elseif ($mainSpeakerRole) {
                ?><span class="partyIndicator d-inline-block text-truncate align-text-top" style="max-width: 200px;" title="<?= h(translateContextValue($mainSpeakerRole)) ?>"><?= h(translateContextValue($mainSpeakerRole)) ?></span><?php 
                } ?> - <?= h($speech["relationships"]["agendaItem"]["data"]["attributes"]["title"]) ?></h3>
            <?php
            // Adds the whole speech. Narrowing to a passage is the transcript
            // selection popover's job. The flag/login check is inline because
            // this file is also fetched directly as an AJAX fragment, so it
            // cannot rely on the surrounding page having made it.
            if (!empty($_SESSION["login"]) && !empty($config["allow"]["playlists"])):
            ?>
            <button type="button" class="btn btn-sm btn-outline-primary addToPlaylistButton playerAddToPlaylist"
                    data-media-id="<?= hAttr($speech["id"]) ?>"
                    data-parliament="<?= hAttr($speech["attributes"]["parliament"] ?? '') ?>"
                    title="<?= hAttr(L::playlistAddTo()) ?>"><span class="icon-plus"></span> <?= L::playlistAddTo(); ?></button>
            <?php endif; ?>
        </div>
        <div class="playerTabs">
            <ul class="nav nav-tabs flex-nowrap" role="tablist">
                <li class="nav-item">
                    <a class="nav-link active" id="proceedings-tab" data-bs-toggle="tab" data-bs-target="#proceedings" role="tab" aria-controls="proceedings" aria-selected="true">
                        <span class="tabTitle"><?= L::proceedings() ?></span><span class="icon-doc-text-1"></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="relationships-tab" data-bs-toggle="tab" data-bs-target="#relationships" role="tab" aria-controls="relationships" aria-selected="true">
                        <span class="tabTitle"><?= L::relationships(); ?></span><span class="icon-flow-cascade"></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="data-tab" data-bs-toggle="tab" data-bs-target="#data" role="tab" aria-controls="data" aria-selected="true">
                        <span class="tabTitle"><?= L::data(); ?></span><span class="icon-download"></span>
                    </a>
                </li>
            </ul>
        </div>
    </div>
    <div id="OPTV_Player"></div>
</div>
<div id="quoteDisplayModal" class="modal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><span class="icon-share"></span> <?= L::quoteDisplay(); ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning"><?= L::messageQuoteDisplayPart1(); ?> <b><?= h($mainSpeaker['attributes']['label']) ?></b>? <?= L::messageQuoteDisplayPart2(); ?>!</div>
                <label><b>1. <?= L::selectTheme(); ?></b>:</label>
                <div class="row row-cols-2 mt-2">
                    <div class="col pe-2">
                        <div class="card quotePreview active" data-theme="l">
                            <img class="img-fluid" src="<?= $config["dir"]["root"] ?>/content/client/images/meta-image.php">
                            <div class="antialiased text-break cardMeta">
                                <div class="overflow-hidden select-none cardTitleWrapper">
                                    <div class="cardTitle text-truncate"><?= h($speechTitleShort) ?> | <?= L::brand() ?></div>
                                    <div class="overflow-hidden text-break text-truncate whitespace-no-wrap select-none cardDescription"><?= L::speech().' '.L::onTheSubject().' '.h($speech["relationships"]["agendaItem"]["data"]['attributes']["title"]).' '.L::by().' '.h($mainSpeaker['attributes']['label']).' ('.h($speech["attributes"]["parliamentLabel"]).', '.h($formattedDate).')' ?></div>
                                </div>
                                <div class="overflow-hidden text-truncate text-nowrap cardWebsite">de.openparliament.tv</div>
                            </div>
                        </div>
                    </div>
                    <div class="col ps-2">
                        <div class="card quotePreview" data-theme="d">
                            <img class="img-fluid" src="<?= $config["dir"]["root"] ?>/content/client/images/meta-image.php">
                            <div class="antialiased text-break cardMeta">
                                <div class="overflow-hidden select-none cardTitleWrapper">
                                    <div class="cardTitle text-truncate"><?= h($speechTitleShort) ?> | <?= L::brand() ?></div>
                                    <div class="overflow-hidden text-break text-truncate whitespace-no-wrap select-none cardDescription"><?= L::speech().' '.L::onTheSubject().' '.h($speech["relationships"]["agendaItem"]["data"]['attributes']["title"]).' '.L::by().' '.h($mainSpeaker['attributes']['label']).' ('.h($speech["attributes"]["parliamentLabel"]).', '.h($formattedDate).')' ?></div>
                                </div>
                                <div class="overflow-hidden text-truncate text-nowrap cardWebsite">de.openparliament.tv</div>
                            </div>
                        </div>
                    </div>
                </div>
                <small class="d-block mt-2 text-muted"><?= L::quoteDisplayMessageTheme(); ?></small>
                <div class="form-group mt-3">
                    <label for="quoteURL"><b>2. <?= L::quoteDisplayMessageURL(); ?></b>:</label>
                    <textarea id="quoteURL" class="form-control mt-2" type="text" name="quoteURL" rows=3></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="w-100 btn btn-sm btn-secondary" data-bs-dismiss="modal"><?= L::close(); ?></button>
            </div>
        </div>
    </div>
</div>
<div id="videoAttribution" class="copyrightInfo" style="display: none;"><span class="icon-info-circled"></span><span class="copyrightText"><?= L::source(); ?>: <?= h($speech["attributes"]["creator"]) ?>, <?= safeHtml($speech["attributes"]["license"]) ?></span></div>
<div class="modal fade" id="nerModal" tabindex="-1" aria-labelledby="nerModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="nerModalTitle"><?= L::automaticallyDetected(); ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body"><?= L::messageAutomaticallyDetected(); ?></div>
        </div>
    </div>
</div>