<?php defined('OPTV') or die();
if (!isset($page)) {
	$page = ''; // Initialize $page if not set
}
?>
<header>
	<?php if (isset($searchAvailable) && $searchAvailable === false): ?>
	<div class="text-center alert m-0 px-1 py-0 alert-warning" style="font-size: 14px;"><span class="icon-attention mr-1"></span><?= L::messageServiceSearchUnavailable(); ?></div>
	<?php endif; ?>
	<nav class="navbar justify-content-between navbar-light">
		<div class="container-fluid px-0">
			<div class="<?=($page != "media") ? "flex-fill" : ""?>">
				<a href="<?= $config["dir"]["root"] ?>/" class="breadcrumb-page navbar-text large brand">
				<?php 
				if ($page != "media") {
					if ($page == "search" || $page == "main") {
						$brandClass = "d-block";
					} else {
						$brandClass = "d-none d-md-inline";
					} 
					
				} else {
					// Left out where the center options stand beside it and take its room: on a small screen they are a bar at the bottom of the window
					$brandClass = "d-inline d-md-none d-lg-inline";
				}
				?>
					<?php
					// The mark for light and for dark mode, each from custom/ where the instance has its own. Both are in the page because the colour scheme is switched in the browser; CSS shows one.
					$brandMarks = [];
					foreach (["optv-mark-compact.png", "optv-mark-compact-white.png"] as $brandMarkFile) {
						$brandMarks[] = $config["dir"]["root"].(file_exists(__DIR__."/../custom/content/client/images/".$brandMarkFile) ? "/custom" : "")."/content/client/images/".$brandMarkFile."?v=".$config["version"];
					}
					?>
					<img class="brandMark" src="<?= hAttr($brandMarks[0]) ?>" alt=""><img class="brandMark brandMarkDarkmode" src="<?= hAttr($brandMarks[1]) ?>" alt="" loading="lazy"><span class="<?= $brandClass ?>"><?=$config["customization"]["wordmark"]?></span>
				</a>
				<?php 
					if (isset($pageBreadcrumbs)) {
						foreach ($pageBreadcrumbs as $breadcrumb) {
							if (isset($breadcrumb["path"])) {
								echo '<div class="breadcrumb-page">
									<span class="navbar-text breadcrumb-separator  text-truncate">/</span><a href="'.$config["dir"]["root"].$breadcrumb["path"].'" class="navbar-text ps-0 pe-0 text-truncate">'.$breadcrumb["label"].'</a>
								</div>';
							} else {
								echo '<div class="breadcrumb-page">
									<span class="navbar-text breadcrumb-separator  text-truncate">/</span><span class="navbar-text ps-0 pe-0 text-truncate">'.$breadcrumb["label"].'</span>
								</div>';
							}
						}
					}
				?>
			</div>
			
			<?php
			if (isset($_REQUEST["a"]) && $_REQUEST["a"] == "media" && isset($isResult) && $isResult) {
				$autoplayResultsClass = (isset($_REQUEST['playresults']) && boolval($_REQUEST['playresults'])) ? "active" : "";
				// Remove unwanted parameters and rebuild clean parameter string
				$backParamStr = preg_replace('/[?&](playresults=[0-1]|context=[^&]+|id=[^&]+|playlist=[^&]+)/', '', $paramStr);
				$backParamStr = preg_replace('/^&|&&+/', '&', $backParamStr);
				// Strip a leading '?' or '&' (the removed id/playresults param may or
				// may not have been the first one) before re-prepending a single '?'.
				$backParamStr = ltrim($backParamStr, '?&');
				if ($backParamStr !== '') {
					$backParamStr = '?' . $backParamStr;
				}
			?>
				<div class="navbarCenterOptions">
					<?php
					// Playing through a playlist? Then "back" belongs to the
					// playlist, not to a search that was never run.
					$queueEnabled = !empty($config["allow"]["playlists"]);
					$queuePlaylistToken = $queueEnabled ? ($_REQUEST["playlist"] ?? null) : null;
					if ($queuePlaylistToken):
					?>
					<a href='<?= $config["dir"]["root"]."/playlist/".hAttr($queuePlaylistToken) ?>' class="btn btn-sm border-end-0 rounded-0 rounded-start"><span class="icon-left-open-big"></span><span class="icon-list-numbered"></span><span class="visually-hidden"><?= L::playlists(); ?></span></a>
					<?php else: ?>
					<a href='<?= $config["dir"]["root"]."/search".$backParamStr ?>' class="btn btn-sm border-end-0 rounded-0 rounded-start"><span class="icon-left-open-big"></span><span class="icon-search"></span><span class="visually-hidden"><?= L::backToResults(); ?></span></a>
					<?php endif; ?>
					<?php if ($queueEnabled): ?>
					<div id="prevResultVideoButton" class="btn btn-sm border-end-0 rounded-0" disabled="true" title="<?= hAttr(L::previousResult()) ?>"><span class="icon-fast-bw"></span><span class="visually-hidden"><?= L::previousResult(); ?></span></div>
					<?php endif; ?>
					<div id="prevResultSnippetButton" class="btn btn-sm border-end-0 rounded-0" disabled="true" title="<?= hAttr(L::previousSpeech()) ?>"><span class="icon-left-open-big"></span><span class="visually-hidden"><?= L::previousSpeech(); ?></span></div>
					<?php if ($queueEnabled): ?>
					<div id="nextResultSnippetButton" class="btn btn-sm border-end-0 rounded-0" disabled="true" title="<?= hAttr(L::nextSpeech()) ?>"><span class="icon-right-open-big"></span><span class="visually-hidden"><?= L::nextSpeech(); ?></span></div>
					<div id="nextResultVideoButton" class="btn btn-sm border-end-0 rounded-0" disabled="true" title="<?= hAttr(L::nextResult()) ?>"><span class="icon-fast-fw"></span><span class="visually-hidden"><?= L::nextResult(); ?></span></div>
					<div id="toggleQueuePanel" class="btn btn-sm rounded-0 rounded-end" role="button" aria-expanded="false" title="<?= hAttr(L::queueShow()) ?>"><span class="icon-list-numbered"></span><span id="queuePosition" class="queuePositionIndicator ms-1" hidden></span><span class="visually-hidden"><?= L::queuePanelTitle(); ?></span></div>
					<?php else: ?>
					<div id="nextResultSnippetButton" class="btn btn-sm rounded-0 rounded-end" disabled="true" title="<?= hAttr(L::nextSpeech()) ?>"><span class="icon-right-open-big"></span><span class="visually-hidden"><?= L::nextSpeech(); ?></span></div>
					<?php endif; ?>
					<div id="toggleAutoplayResults" class="navbar-text switch-container <?=$autoplayResultsClass?>">
						<span class="switch">
							<span class="slider round"></span>
						</span><span class="d-none d-lg-inline"><?= L::autoplayResults(); ?></span>
					</div>
				</div>
			<?php
			}
			?>
			<div class="navbarRightOptions">
				<?php include(__DIR__ . '/components/notification-bell.php'); ?>
				<div class="dropdown d-inline">
					<button class="btn btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><?= L::menu(); ?> <span class="icon-menu"></span></button>
					<div class="dropdown-menu dropdown-menu-end navMenu">
						<div id="toggleDarkmode" style="padding-left: 1.5rem;" class="navbar-text switch-container <?= ($color_scheme == "dark") ? "active" : "" ?>">
							<span class="switch">
								<span class="slider round"></span>
							</span><span class="d-inline">Dark Mode</span>
						</div>
						<div class="dropdown-divider"></div>
						<div class="py-2 px-4"><?= L::chooseLanguage(); ?>:</div>
						<div class="btn-group-vertical d-block px-4 mb-3" role="group">
							
							<?php
							global $acceptLang, $url, $urlWithoutParams;
							
							if (!isset($url)) {
								$url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
							}
							
							if (!isset($urlWithoutParams)) {
								$urlWithoutParams = strtok($_SERVER["REQUEST_URI"], '?');
							}
							
							$queryString = parse_url($url, PHP_URL_QUERY);
							$params = [];
							if ($queryString) {
							  parse_str($queryString, $params);
							}
							unset($params['lang']); // Remove existing lang parameter if present
							
							foreach ($acceptLang as $thisLang) {
								$params['lang'] = $thisLang["short"];
								$langUrl = $urlWithoutParams . '?' . http_build_query($params);
								echo "<a class='btn btn-sm langswitch".(($lang==$thisLang["short"])?" active" : "")."' href='".$langUrl."' target='_self' data-lang='".$thisLang["short"]."'>".$thisLang["name"]."</a>";
							} ?>
						</div>
						<div class="dropdown-divider"></div>
						<a class="dropdown-item <?= ($page == "manage") ? "active" : "" ?><?= (empty($_SESSION["login"])) ? " d-none" : "" ?>" href="<?= $config["dir"]["root"] ?>/manage"><span class="nav-label" data-label="Dashboard">Dashboard</span></a>
						<!--
						<a class="dropdown-item <?= ($page == "login") ? "active" : "" ?><?= (isset($_SESSION["login"]) && $_SESSION["login"]) ? " d-none" : "" ?>" href="<?= $config["dir"]["root"] ?>/login"><?= L::login(); ?> <span class="icon-login"></span></a>
						<a class="dropdown-item <?= ($page == "register") ? "active" : "" ?><?= (isset($_SESSION["login"]) && $_SESSION["login"]) ? " d-none" : "" ?>" href="<?= $config["dir"]["root"] ?>/register"><?= L::registerNewAccount(); ?></a>
						-->
						<a class="dropdown-item <?= ($page == "logout") ? "active" : "" ?><?= (empty($_SESSION["login"])) ? " d-none" : "" ?>" href="<?= $config["dir"]["root"] ?>/logout"><span class="nav-label" data-label="<?= hAttr(L::logout()) ?>"><?= L::logout(); ?></span> <span class="icon-logout"></span></a>
						<!--<div class="dropdown-divider"></div>-->
						<a class="dropdown-item <?= ($page == "about") ? "active" : "" ?>" href="<?= $config["dir"]["root"] ?>/about"><span class="nav-label" data-label="<?= hAttr(L::about()) ?>"><?= L::about(); ?></span></a>
						<div class="dropdown-divider"></div>
						<a class="dropdown-item <?= ($page == "datapolicy") ? "active" : "" ?>" href="<?= $config["dir"]["root"] ?>/datapolicy"><span class="nav-label" data-label="<?= hAttr(L::dataPolicy()) ?>"><?= L::dataPolicy(); ?></span></a>
						<a class="dropdown-item <?= ($page == "imprint") ? "active" : "" ?>" href="<?= $config["dir"]["root"] ?>/imprint"><span class="nav-label" data-label="<?= hAttr(L::imprint()) ?>"><?= L::imprint(); ?></span></a>
					</div>
				</div>
			</div>
		</div>
	</nav>
</header>