/**
 * MediaResults - Universal Media Result Display Manager
 * 
 * Handles loading, pagination, and sorting of media search results across all contexts:
 * - URL-driven pages (search, manage-media) 
 * - Embedded views (entity pages with multiple result containers)
 * 
 * Supports both grid and table views, with context-aware pagination.
 *
 * The grid component lays its speeches out in one of three ways — the card
 * grid, a list with one row per speech, a timeline (media-timeline.js). Which
 * one is part of the query (`view=list`, `view=timeline`; none is the grid), so
 * it travels with the query like the sort does: into the address on URL-driven
 * pages, and per result container on embedded ones.
 */

class MediaResultsManager {
    constructor(options = {}) {
        this.container = options.container || '#speechListContainer';
        this.mode = options.mode || 'embedded'; // 'url-driven' or 'embedded'
        this.view = options.view || 'grid'; // 'grid' or 'table'
        this.baseUrl = options.baseUrl || 'search'; // for URL-driven mode
        this.currentQuery = options.query || '';
        this.isLoading = false;
        // Called with the first and the last day the timeline shows, and with
        // nulls when there is no timeline
        this.onTimelineRange = options.onTimelineRange || null;
        // Whether the timeline draws its columns smaller away from the middle.
        // It does unless a list asks for all of them at one size.
        this.timelineFisheye = options.timelineFisheye !== false;
        this.timeline = null;
        this.firstResultHref = null;
        // The sort the timeline replaced with a date sort, to bring back on leaving it
        this.sortBeforeTimeline = null;
        
        this.init();
    }
    
    init() {
        // Only initialize if container exists
        if ($(this.container).length === 0) {
            console.warn('MediaResults: Container not found:', this.container);
            return;
        }
        
        // Initial setup - events will be bound when results are loaded
    }
    
    /**
     * Load media results with given query parameters
     */
    loadResults(query = '', updateHistory = true) {
        if (this.isLoading) {
            return;
        }
        
        this.isLoading = true;
        this.currentQuery = query;
        
        $(this.container + ' .loadingIndicator').show();
        
        // Determine component URL and parameters
        const componentUrl = config.dir.root + `/content/components/result-${this.view}.php`;
        const includeAllParam = this.view === 'table' ? '&includeAll=true' : '';
        const paginationModeParam = `&paginationMode=${this.mode}&baseUrl=${this.baseUrl}`;
        
        // Check if we should show home intro (only for search page with no valid criteria)
        const showHomeParam = this.shouldShowHome(query) ? '&showHome=1' : '';
        
        $.ajax({
            method: "POST",
            url: `${componentUrl}?a=search${includeAllParam}&queryOnly=1${paginationModeParam}${showHomeParam}&${query}`
        }).done((data) => {
            this.destroyTimeline();
            $(this.container + ' .resultWrapper').html($(data));
            $(this.container + ' .loadingIndicator').hide();
            
            // Set sort dropdown value. The timeline offers the date and topic
            // sorts only and arrives with the one in use selected.
            const sortValue = this.getQueryParam('sort', query) || 'relevance';
            const sortSelect = $(this.container + ' [name="sort"]');
            if (sortSelect.find('option').filter((i, option) => option.value === sortValue).length) {
                sortSelect.val(sortValue);
            }
            
            // The first speech of the list, which "play all" starts with. Read
            // before the timeline takes the cards and puts them in its order.
            this.firstResultHref = $(this.container + ' .resultWrapper .resultItem .resultLink').first().attr('href') || null;
            
            this.setupPagination();
            this.setupSorting();
            this.setupViewToggle();
            this.setupListRows();
            this.setupTimeline();
            this.setupPlayButton();
            this.autoPlayIfRequested();
            
            // Update URL for URL-driven mode
            if (this.mode === 'url-driven' && updateHistory) {
                this.updateBrowserHistory(query);
            }
            
            this.isLoading = false;
            
            // Update filter bar visibility based on search criteria
            this.updateFilterBarVisibility(query);
            
            // Trigger callback if provided
            if (this.onResultsLoaded) {
                this.onResultsLoaded(data);
            }
            
        }).fail((err) => {
            console.error('MediaResults: Failed to load results', err);
            $(this.container + ' .loadingIndicator').hide();
            this.isLoading = false;
        });
    }
    
    /**
     * Setup pagination based on mode
     */
    setupPagination() {
        const self = this;
        
        if (this.mode === 'embedded') {
            // Convert pagination links to hash-based for embedded mode
            $(this.container + ' .resultWrapper > nav a').each(function() {
                const href = $(this).attr('href');
                if (href && href.startsWith('#page=')) {
                    return; // Already hash-based
                }
                
                const page = self.getQueryParam('page', href) || '1';
                $(this).attr('href', '#page=' + page);
            });
        }
        
        // Bind pagination click events
        $(this.container + ' .resultWrapper > nav a').off('click.mediaResults').on('click.mediaResults', function(evt) {
            evt.preventDefault();
            evt.stopPropagation();
            
            const href = $(this).attr('href');
            let page = 1;
            
            if (href.startsWith('#page=')) {
                page = href.split('#page=')[1];
            } else {
                page = self.getQueryParam('page', href) || '1';
            }
            
            self.goToPage(page);
        });
    }
    
    /**
     * Setup sorting dropdown
     */
    setupSorting() {
        const self = this;
        
        $(this.container + ' [name="sort"]').off('change.mediaResults').on('change.mediaResults', function() {
            const sortValue = $(this).val();
            self.updateSort(sortValue);
        });
    }
    
    /**
     * Setup play button
     */
    setupPlayButton() {
        const self = this;
        
        $(this.container + ' #play-submit').off('click.mediaResults').on('click.mediaResults', function() {
            if (self.firstResultHref) {
                location.href = self.firstResultHref + '&playresults=1';
            }
        });
    }
    
    /**
     * The view in use: 'grid', 'list' or 'timeline'
     */
    getView(query = this.currentQuery) {
        const view = this.getQueryParam('view', query);
        return view === 'list' || view === 'timeline' ? view : 'grid';
    }
    
    /**
     * Setup the Grid / List / Timeline toggle of the summary row
     */
    setupViewToggle() {
        const self = this;
        
        $(this.container + ' .viewToggle button').off('click.mediaResults').on('click.mediaResults', function() {
            self.setView($(this).attr('data-view'));
        });
    }
    
    /**
     * Switch the view.
     *
     * A timeline is ordered by time: entering it from any other sort switches
     * to newest first, and leaving it brings that sort back — unless another
     * one was chosen in the timeline.
     */
    setView(view) {
        const current = this.getView();
        if (view === current || !['grid', 'list', 'timeline'].includes(view)) {
            return;
        }
        
        const params = new URLSearchParams(this.currentQuery);
        const sort = params.get('sort') || 'relevance';
        params.delete('page');
        params.delete('view');
        if (view !== 'grid') {
            params.set('view', view);
        }
        
        if (view === 'timeline') {
            this.sortBeforeTimeline = null;
            if (!/^(date|topic)-/.test(sort)) {
                this.sortBeforeTimeline = sort;
                params.set('sort', 'date-desc');
            }
        } else if (current === 'timeline' && this.sortBeforeTimeline) {
            if (sort === 'date-desc') {
                params.delete('sort');
                if (this.sortBeforeTimeline !== 'relevance') {
                    params.set('sort', this.sortBeforeTimeline);
                }
            }
            this.sortBeforeTimeline = null;
        }
        
        this.loadResults(params.toString());
    }
    
    /**
     * Carry the view in use into a query that was built without it — the
     * filter form of the search page serializes its fields, and the view is
     * not one of them.
     */
    keepView(query) {
        const view = this.getView();
        if (view === 'grid') {
            return query;
        }
        
        const params = new URLSearchParams(query);
        params.set('view', view);
        if (view === 'timeline' && !/^(date|topic)-/.test(params.get('sort') || '')) {
            params.set('sort', 'date-desc');
        }
        return params.toString();
    }
    
    /**
     * List view: a row opens to the passages that matched or, without any, to the beginning of the speech. The play icon, and a click with a modifier key, go to the speech as the row's link does where there is nothing to open.
     */
    setupListRows() {
        const list = document.querySelector(this.container + ' .resultList.listView');
        if (!list) {
            return;
        }
        
        list.querySelectorAll('.resultItem.hits .resultLink, .resultItem.excerpt .resultLink').forEach((link) => link.setAttribute('aria-expanded', 'false'));
        
        // In the capture phase, ahead of the page transition every local link
        // carries (updateLinkTransitions in generic.js), which would otherwise
        // take the click and leave the page.
        list.addEventListener('click', (evt) => {
            const link = evt.target.closest('.resultItem.hits .resultLink, .resultItem.excerpt .resultLink');
            if (!link || evt.metaKey || evt.ctrlKey || evt.shiftKey || evt.altKey || evt.target.closest('.icon-play-1')) {
                return;
            }
            evt.preventDefault();
            evt.stopPropagation();
            
            const open = link.closest('.resultItem').classList.toggle('open');
            link.setAttribute('aria-expanded', String(open));
        }, true);
    }
    
    /**
     * Timeline view: hand the cards of the first page to the timeline, which
     * fetches the pages after it as it is scrolled
     */
    setupTimeline() {
        const root = document.querySelector(this.container + ' .speechTimeline');
        if (!root || typeof OptvMediaTimeline === 'undefined') {
            return;
        }
        
        // The cards leave the page while they are out of view, so they get
        // the page transition of local links here, not with the rest of the
        // page; those of the later pages get it as they arrive.
        this.addLinkTransitions(root);
        
        const query = this.currentQuery;
        this.timeline = OptvMediaTimeline.create(root, {
            order: root.getAttribute('data-order'),
            unit: root.getAttribute('data-unit'),
            pages: parseInt(root.getAttribute('data-pages'), 10) || 1,
            loadPage: (page) => this.loadTimelinePage(query, page),
            onRange: this.onTimelineRange,
            fisheye: this.timelineFisheye
        });
    }
    
    /**
     * The cards of one page of the list, for the timeline
     */
    loadTimelinePage(query, page) {
        const params = new URLSearchParams(query);
        params.set('page', page);
        
        const url = config.dir.root + `/content/components/result-${this.view}.php`
            + `?a=search&queryOnly=1&itemsOnly=1&paginationMode=${this.mode}&baseUrl=${this.baseUrl}&${params.toString()}`;
        
        return fetch(url, { method: 'POST', credentials: 'same-origin' })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('MediaResults: Failed to load page ' + page);
                }
                return response.text();
            })
            .then((html) => {
                const fragment = document.createElement('template');
                fragment.innerHTML = html;
                const cards = Array.from(fragment.content.querySelectorAll('.resultItem'));
                this.addLinkTransitions(cards);
                return cards;
            });
    }
    
    /**
     * Give the links inside `scope` the page transition (generic.js)
     */
    addLinkTransitions(scope) {
        if (typeof updateLinkTransitions === 'function') {
            updateLinkTransitions(scope);
        }
    }
    
    /**
     * End the timeline of the results that are being replaced
     */
    destroyTimeline() {
        if (this.timeline) {
            this.timeline.destroy();
            this.timeline = null;
        }
        if (this.onTimelineRange) {
            this.onTimelineRange(null, null);
        }
    }
    
    /**
     * Start playback straight away when the URL asks for it.
     *
     * This is what makes `/search?<criteria>&playresults=1` a shareable "play
     * this query" link: the alerts list builds one per alert, and anything else
     * holding a set of search criteria can do the same without first having to
     * resolve which speech comes first.
     *
     * The parameter is dropped from the address bar before leaving, so coming
     * back from the player lands on the result list instead of bouncing
     * forwards again.
     */
    autoPlayIfRequested() {
        if (this.autoPlayHandled || this.mode !== 'url-driven') {
            return;
        }
        if (!/(^|[?&])playresults=1(&|$)/.test(window.location.search)) {
            return;
        }

        this.autoPlayHandled = true;

        const href = this.firstResultHref;
        if (!href) {
            return;
        }

        const cleaned = window.location.search
            .replace(/([?&])playresults=1(&|$)/, '$1')
            .replace(/[?&]$/, '');
        history.replaceState(null, '', window.location.pathname + cleaned);

        location.href = href + '&playresults=1';
    }

    /**
     * Navigate to specific page
     */
    goToPage(page) {
        const newQuery = this.updateQueryParam(this.currentQuery, 'page', page);
        this.loadResults(newQuery);
    }
    
    /**
     * Update sort order
     */
    updateSort(sortValue) {
        let newQuery = this.removeQueryParam(this.currentQuery, 'sort');
        if (sortValue && sortValue !== 'relevance') {
            newQuery = this.updateQueryParam(newQuery, 'sort', sortValue);
        }
        this.loadResults(newQuery);
    }
    
    /**
     * Update browser history for URL-driven mode
     */
    updateBrowserHistory(query) {
        if (this.mode === 'url-driven') {
            // Ensure baseUrl starts with / for absolute path
            const baseUrl = this.baseUrl.startsWith('/') ? this.baseUrl : '/' + this.baseUrl;
            const newUrl = baseUrl + (query ? '?' + query : '');
            history.pushState(null, '', newUrl);
        }
    }
    
    /**
     * Determine if home intro should be shown (search page only, no valid criteria)
     */
    shouldShowHome(query) {
        // Only show home intro on search page
        if (this.baseUrl !== 'search' && this.baseUrl !== '/search') {
            return false;
        }
        
        // Check if there are valid search criteria in the query
        const urlParams = new URLSearchParams(query);
        const hasValidCriteria = urlParams.get('q') || 
                                urlParams.get('personID') || urlParams.has('personID[]') ||
                                urlParams.get('organisationID') || urlParams.has('organisationID[]') ||
                                urlParams.get('documentID') || urlParams.has('documentID[]') ||
                                urlParams.get('termID') || urlParams.has('termID[]') ||
                                urlParams.get('sessionID') || urlParams.has('sessionID[]') ||
                                urlParams.get('agendaItemID') || urlParams.has('agendaItemID[]') ||
                                urlParams.get('electoralPeriodID') || urlParams.has('electoralPeriodID[]');
        
        return !hasValidCriteria;
    }
    
    /**
     * Update filter bar visibility based on search criteria
     * Shows filter bar when there are valid search criteria (opposite of shouldShowHome logic)
     */
    updateFilterBarVisibility(query) {
        // Show filter container when there are valid search criteria
        // (inverse of shouldShowHome logic)
        const shouldShowFilters = !this.shouldShowHome(query);
        
        if (shouldShowFilters) {
            $('.filterContainer').css('display', '');
        } else {
            $('.filterContainer').hide();
        }
    }
    
    /**
     * Utility: Extract parameter value from query string
     */
    getQueryParam(param, queryString) {
        if (!queryString) return null;
        
        const urlParams = new URLSearchParams(queryString.split('?')[1] || queryString);
        return urlParams.get(param);
    }
    
    /**
     * Utility: Update parameter in query string
     */
    updateQueryParam(queryString, param, value) {
        const separator = queryString.includes('?') ? '&' : (queryString ? '&' : '');
        const cleanQuery = this.removeQueryParam(queryString, param);
        return cleanQuery + separator + param + '=' + encodeURIComponent(value);
    }
    
    /**
     * Utility: Remove parameter from query string
     */
    removeQueryParam(queryString, param) {
        if (!queryString) return '';
        
        return queryString.replace(new RegExp(`[?&]${param}=[^&]*`, 'g'), '')
                         .replace(/^&/, '?')
                         .replace(/[?&]$/, '');
    }
    
    /**
     * Set callback for when results are loaded
     */
    onLoaded(callback) {
        this.onResultsLoaded = callback;
    }
    
    /**
     * Get current query
     */
    getCurrentQuery() {
        return this.currentQuery;
    }
    
    /**
     * Destroy the manager and clean up events
     */
    destroy() {
        $(this.container + ' .resultWrapper > nav a').off('click.mediaResults');
        $(this.container + ' [name="sort"]').off('change.mediaResults');
        $(this.container + ' #play-submit').off('click.mediaResults');
        $(this.container + ' .viewToggle button').off('click.mediaResults');
        this.destroyTimeline();
    }
}

// Global instances registry for multiple managers on same page
window.mediaResultsManagers = window.mediaResultsManagers || {};

/**
 * Factory function to create or get MediaResults manager
 */
function getMediaResultsManager(containerId, options = {}) {
    const id = containerId.replace('#', '');
    
    if (!window.mediaResultsManagers[id]) {
        window.mediaResultsManagers[id] = new MediaResultsManager({
            container: containerId,
            ...options
        });
    }
    
    return window.mediaResultsManagers[id];
}

/**
 * Legacy compatibility function - replaces updateMediaList from searchResults.js
 */
function updateMediaList(query, targetSelector) {
    targetSelector = targetSelector || '#speechListContainer';
    
    const manager = getMediaResultsManager(targetSelector, {
        mode: 'embedded',
        view: 'grid',
        // The days the timeline shows go to the window on the bars of the page, where it has them (timeline.js)
        onTimelineRange: (from, to) => {
            if (typeof window.updateResultTimelineWindow === 'function') {
                window.updateResultTimelineWindow(targetSelector, from, to);
            }
        }
    });
    
    manager.loadResults(query, false);
}