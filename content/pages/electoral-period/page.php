<?php defined('OPTV') or die(); ?>
<?php $this->layout('layout/default') ?>
<?php
require_once(__DIR__ . '/../../../modules/utilities/entities.php');
require_once(__DIR__ . '/../../../modules/utilities/structure-labels.php');
$flatDataArray = flattenEntityJSON($apiResult["data"]);

// The electoral period as a structure node, for the name and the dates in the header.
$electoralPeriodNode = [
	"type" => "electoralPeriod",
	"number" => $apiResult["data"]["attributes"]["number"],
	"dateStart" => $apiResult["data"]["attributes"]["dateStart"],
	"dateEnd" => $apiResult["data"]["attributes"]["dateEnd"],
];
$electoralPeriodSessions = $structure["sessions"] ?? [];
?>
<main class="container-fluid subpage">
	<div class="detailsHeader">
		<div class="row" style="position: relative; z-index: 1">
			<div class="col-12">
				<div class="row align-items-center">
					<div class="col flex-grow-0 d-none d-sm-block detailsThumbnailContainer">
						<div class="rounded-circle">
							<span class="typeIcon" data-type="electoralPeriod"></span>
						</div>
					</div>
					<div class="col">
						<?php
						$structurePath = [["label" => $apiResult["data"]["attributes"]["parliamentLabel"]]];
						include(__DIR__."/../../components/structure-path.php");
						?>
						<h2 class="mt-2"><?= h(optvStructureLabel($electoralPeriodNode)) ?></h2>
						<div class="structureWhen"><span><?= h(optvStructureDateLabel($electoralPeriodNode)) ?></span></div>
					</div>
					<?php if (!empty($structure["previous"]) || !empty($structure["next"])) { ?>
					<div class="col-12 col-xl-auto structureSteps">
						<?php
						// The electoral period before and the one after, as the same card the lists use.
						foreach (["previous", "next"] as $structureStep) {
							if (empty($structure[$structureStep])) {
								continue;
							}
							$structureItem = $structure[$structureStep];
							$structureItemOptions = ["step" => $structureStep, "classes" => ""];
							include(__DIR__."/../../components/structure-item.php");
						}
						?>
					</div>
					<?php } ?>
				</div>
			</div>
			<div class="col-12">
				<hr>
				<div class="resultTimeline" data-filter-key="electoralPeriodID" data-filter-value="<?= hAttr($apiResult["data"]["id"]) ?>"></div>
			</div>
		</div>
	</div>
	<div class="row">
		<div class="col-12">
			<ul class="nav nav-tabs modern-tabs" role="tablist">
				<li class="nav-item">
					<a class="nav-link active" id="sessions-tab" data-bs-toggle="tab" data-bs-target="#sessions" role="tab" aria-controls="sessions" aria-selected="true"><span class="icon-type-session"></span><span class="nav-item-label"><?= L::sessions() ?></span><?php if (isset($structure["sessionCount"])) { ?><span class="nav-item-count"><?= h(number_format($structure["sessionCount"])) ?></span><?php } ?></a>
				</li>
				<li class="nav-item">
					<a class="nav-link" id="media-tab" data-bs-toggle="tab" data-bs-target="#media" role="tab" aria-controls="media" aria-selected="false"><span class="icon-type-speech"></span><span class="nav-item-label"><?= L::relatedMedia() ?></span><?php if (isset($structure["speechCount"])) { ?><span class="nav-item-count"><?= h(number_format($structure["speechCount"])) ?></span><?php } ?></a>
				</li>
				<?php if (!empty($config["allow"]["statistics"])) { ?>
				<li class="nav-item">
					<a class="nav-link" id="statistics-tab" data-bs-toggle="tab" data-bs-target="#statistics" role="tab" aria-controls="statistics" aria-selected="false"><span class="nav-item-label"><?= L::statistics() ?></span></a>
				</li>
				<?php } ?>
				<li class="nav-item ms-auto">
					<a class="nav-link" id="data-tab" data-bs-toggle="tab" data-bs-target="#data" role="tab" aria-controls="data" aria-selected="true"><span class="icon-download"></span><span class="nav-item-label d-none d-sm-inline"><?= L::data() ?></span></a>
				</li>
			</ul>
			<div class="tab-content modern-tabs">
				<div class="tab-pane fade show active" id="sessions" role="tabpanel" aria-labelledby="sessions-tab">
					<div class="row">
						<div class="col-12 col-lg-9">
							<div class="structureList">
							<?php
							// The sessions, newest first, under the month they took place in. The page says which electoral period this is, so a session does not.
							$structureGroup = null;
							foreach ($electoralPeriodSessions as $structureItem) {
								$structureMonth = optvFormatDate($structureItem["dateStart"], "Y-m");
								if ($structureMonth !== '' && $structureMonth !== $structureGroup) {
									// The number of the month is what is printed here; the script at the end of the page turns it into the name of the month in the language of the page.
									echo '<h3 class="structureGroup" data-month="'.hAttr($structureMonth).'">'.h(optvFormatDate($structureItem["dateStart"], "m/Y")).'</h3>';
									$structureGroup = $structureMonth;
								}
								$structureItemOptions = [];
								include(__DIR__."/../../components/structure-item-large.php");
							}
							?>
							</div>
						</div>
						<aside class="col-12 col-lg-3 structureSidebar"></aside>
					</div>
				</div>
				<div class="tab-pane fade" id="media" role="tabpanel" aria-labelledby="media-tab">
					<div id="speechListContainer">
						<div class="resultWrapper"></div>
						<div class="loadingIndicator">
							<div class="workingSpinner" style="position: fixed; top: 65%;"></div>
						</div>
					</div>
				</div>
				<?php if (!empty($config["allow"]["statistics"])) { ?>
				<div class="tab-pane fade" id="statistics" role="tabpanel" aria-labelledby="statistics-tab">
					<?php
					$scopeStatsParam = 'electoralPeriodID';
					$scopeStatsValue = $data['id'] ?? '';
					include_once(__DIR__ . '/../../components/scope-statistics.php');
					?>
				</div>
				<?php } ?>
				<div class="tab-pane fade bg-white" id="data" role="tabpanel" aria-labelledby="data-tab">
					<div class="bg-white border p-3">
						<?php include_once(__DIR__ . '/../../components/entity-data.php'); ?>
					</div>
				</div>
			</div>
		</div>
	</div>
</main>
<script type="text/javascript" src="<?= $config["dir"]["root"] ?>/content/client/js/media-results.js?v=<?= $config["version"] ?>"></script>
<script type="text/javascript" src="<?= $config["dir"]["root"] ?>/content/client/js/timeline.js?v=<?= $config["version"] ?>"></script>
<script type="text/javascript">
	$(document).ready( function() {
		// The bars show this electoral period alone
		renderFilteredResultTimeline('.resultTimeline', { electoralPeriod: <?= json_encode($apiResult["data"]["id"], JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) ?> });
		// The headings of the session list name their month in the language of the page.
		document.querySelectorAll('.structureGroup[data-month]').forEach(function(heading) {
			var parts = heading.getAttribute('data-month').split('-');
			heading.textContent = new Date(Date.UTC(parts[0], parts[1] - 1, 15)).toLocaleDateString(document.documentElement.lang || undefined, { month: 'long', year: 'numeric', timeZone: 'UTC' });
		});
		updateMediaList(<?= json_encode("electoralPeriodID=" . $apiResult["data"]["id"] . "&sort=date-asc", JSON_HEX_QUOT | JSON_HEX_APOS) ?>);
		$('#dataTable').bootstrapTable({
			classes: 'table-striped table-bordered',
			showToggle: false,
			multiToggleDefaults: [],
			search: true,
			searchAlign: 'left',
			buttonsAlign: 'right',
			showExport: true,
			exportDataType: 'basic',
			exportTypes: ['csv', 'excel', 'txt', 'json'],
			exportOptions: {
				htmlContent: true,
				excelstyles: ['mso-data-placement', 'color', 'background-color'],
				fileName: 'Export',
				onCellHtmlData: function(cell, rowIndex, colIndex, htmlData) {
					var cleanedString = cell.html().replace(/<br\s*[\/]?>/gi, "\r\n");
					//htmlData = cleanedString;
					return htmlData;
				}
			},
			sortName: false,
			cardView: false,
			locale: <?= json_encode($lang, JSON_HEX_QUOT | JSON_HEX_APOS) ?>
		});
	});
</script>