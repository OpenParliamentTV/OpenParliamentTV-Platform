/**
 * Timeline Visualization Module
 * 
 * A reusable timeline visualization component that can be used to display time-based data.
 * This module provides functions to initialize and update a timeline visualization.
 */

(function() {
    'use strict';

    /**
     * Timeline Visualization Class
     * 
     * @param {Object} options - Configuration options for the timeline
     * @param {string|HTMLElement} options.container - The container element where the timeline will be rendered
     * @param {Array} options.data - The data to be displayed in the timeline
     * @param {Date} options.minDate - The minimum date for the timeline
     * @param {Date} options.maxDate - The maximum date for the timeline
     * @param {Object} options.styles - Custom styles for the timeline elements
     * @param {Function} options.onItemClick - Callback function when a timeline item is clicked
     * @param {boolean} options.showElectoralPeriods - Whether to show electoral periods
     * @param {Array} options.electoralPeriods - Electoral periods data
     * @param {boolean} options.showMonths - Whether to name the year the bars start in at their beginning and to mark months between the years, as many as have room
     */
    function TimelineViz(options) {
        this.options = options || {};
        this.container = typeof options.container === 'string' 
            ? document.getElementById(options.container) 
            : options.container;
        
        this.data = options.data || [];
        this.minDate = options.minDate || new Date();
        this.maxDate = options.maxDate || new Date();
        this.styles = options.styles || {};
        this.onItemClick = options.onItemClick || function() {};
        this.showElectoralPeriods = options.showElectoralPeriods || false;
        this.electoralPeriods = options.electoralPeriods || [];
        this.showMonths = options.showMonths || false;
        
        this.init();
        this.setupResizeHandler();
    }

    /**
     * Initialize the timeline visualization
     */
    TimelineViz.prototype.init = function() {
        if (!this.container) {
            console.error('Timeline container not found');
            return;
        }
        
        this.render();
    };

    /**
     * Update the timeline with new data
     * 
     * @param {Array} data - The new data to be displayed
     * @param {Date} minDate - The new minimum date
     * @param {Date} maxDate - The new maximum date
     */
    TimelineViz.prototype.update = function(data, minDate, maxDate) {
        if (data) this.data = data;
        if (minDate) this.minDate = minDate;
        if (maxDate) this.maxDate = maxDate;
        
        this.render();
    };

    /**
     * Render the timeline visualization
     */
    TimelineViz.prototype.render = function() {
        // Clear any existing visualization
        this.container.innerHTML = '';
        
        // Check if the container exists
        if (!this.container) {
            return;
        }
        
        // Get container dimensions
        var containerWidth = this.container.clientWidth;
        var containerHeight = this.container.clientHeight;
        
        // Calculate the total number of days in the date range
        let oneDay = 24 * 60 * 60 * 1000;
        let diffDays = Math.round(Math.abs((this.minDate - this.maxDate) / oneDay));
        
        // Find the highest count for scaling
        let highestCountPerDay = 0;
        for (let i = 0; i < this.data.length; i++) {
            if (this.data[i].count > highestCountPerDay) {
                highestCountPerDay = this.data[i].count;
            }
        }
        
        // Prepare data for D3
        var processedData = [];
        for (let i = 0; i < this.data.length; i++) {
            let item = this.data[i];
            let itemDate = new Date(item.date);
            let daysSinceMinDate = Math.round(Math.abs((this.minDate - itemDate) / oneDay));
            let leftPercent = 100 * (daysSinceMinDate / diffDays);
            
            processedData.push({
                date: item.date,
                count: item.count,
                heightPercent: 100 * (item.count / highestCountPerDay),
                leftPercent: leftPercent,
                year: itemDate.getFullYear(),
                month: itemDate.getMonth(),
                day: itemDate.getDate(),
                originalData: item.originalData || {}
            });
        }
        
        // Create a simple wrapper div for the timeline
        var timelineWrapper = d3.select(this.container)
            .append("div")
            .style("width", "100%")
            .style("height", "100%")
            .style("position", "relative");
        
        // Check if electoral periods will be rendered and add class accordingly
        var drawableElectoralPeriods = this.showElectoralPeriods ? this.getDrawableElectoralPeriods() : [];
        var willShowElectoralPeriods = drawableElectoralPeriods.length > 0;
        if (willShowElectoralPeriods) {
            d3.select(this.container).classed("hasElectoralPeriods", true);
        } else {
            d3.select(this.container).classed("hasElectoralPeriods", false);
        }
        
        // Line 1: Timeline container with data bars (fixed height)
        var timelineContainer = timelineWrapper.append("div")
            .style("width", "100%")
            .style("height", "22px") // Fixed height instead of percentage
            .style("position", "relative");
            
        // Add a horizontal line at the bottom of the timeline
        timelineContainer.append("div")
            .attr("class", "timelineLine")
        
        // Create the timeline bars
        var bars = timelineContainer.selectAll(".timelineBar")
            .data(processedData)
            .enter()
            .append("div")
            .attr("class", "timelineBar")
            .attr("data-date", d => d.date)
            .attr("data-count", d => d.count)
            .style("position", "absolute")
            .style("left", d => d.leftPercent + "%")
            .style("bottom", "0")
            .style("height", d => d.heightPercent + "%");
        
        // Apply custom styles if provided
        if (this.styles.bar) {
            Object.keys(this.styles.bar).forEach(key => {
                bars.style(key, this.styles.bar[key]);
            });
        }
        
        // Add tooltips
        bars.append("title")
            .text(d => d.date + ": " + d.count + " items");
        
        // Add click event if callback is provided
        if (this.onItemClick) {
            bars.on("click", (event, d) => {
                this.onItemClick(d.originalData, event);
            });
        }

        // Line 2: Year timeline (fixed height, hidden on mobile)
        var yearTimeline = timelineWrapper.append("div")
            .attr("class", "yearTimeline d-none d-lg-block")
            .style("width", "100%")
            .style("height", "18px") // Fixed height
            .style("position", "relative");
        
        // Generate years based on minDate and maxDate
        var startYear = this.minDate.getFullYear();
        var endYear = this.maxDate.getFullYear();
        var years = [];
        for (var year = startYear; year <= endYear; year++) {
            years.push(year);
        }
        
        // Add year labels to year timeline
        var yearLabels = yearTimeline.selectAll(".yearLabel")
            .data(years)
            .enter()
            .append("div")
            .attr("class", (d, i) => i === 0 ? "yearLabel d-none" : "yearLabel")
            .style("position", "absolute")
            .style("left", d => {
                // Calculate position based on the first day of the year
                var firstDayOfYear = new Date(d, 0, 1);
                var daysSinceMinDate = Math.round(Math.abs((this.minDate - firstDayOfYear) / oneDay));
                var leftPercent = 100 * (daysSinceMinDate / diffDays);
                
                // Ensure the label is within the container
                return Math.max(0, Math.min(100, leftPercent)) + "%";
            })
            .style("top", "3px")
            .style("padding-left", "4px")
            .text(d => d)
        
        // Apply custom styles to year labels if provided
        if (this.styles.yearLabel) {
            Object.keys(this.styles.yearLabel).forEach(key => {
                yearLabels.style(key, this.styles.yearLabel[key]);
            });
        }
        
        // Add vertical lines to indicate year boundaries
        var yearBoundaries = [];
        for (var year = startYear; year <= endYear; year++) {
            // Calculate position based on the first day of the year
            var firstDayOfYear = new Date(year, 0, 1);
            var daysSinceMinDate = Math.round(Math.abs((this.minDate - firstDayOfYear) / oneDay));
            var leftPercent = 100 * (daysSinceMinDate / diffDays);
            
            // Only add boundaries that are within the visible range
            if (leftPercent >= 0 && leftPercent <= 100) {
                yearBoundaries.push({
                    year: year,
                    leftPercent: leftPercent
                });
            }
        }
        
        // Create a container for the year boundary lines that extends up to timeline container
        var yearLinesContainer = yearTimeline.append("div")
            .style("width", "100%")
            .style("height", "100%")
            .style("position", "absolute")
            .style("pointer-events", "none");
        
        // Add vertical lines for each year boundary
        var yearLines = yearLinesContainer.selectAll(".yearLine")
            .data(yearBoundaries)
            .enter()
            .append("div")
            .attr("class", (d, i) => i === 0 ? "yearLine d-none" : "yearLine")
            .style("position", "absolute")
            .style("left", d => d.leftPercent + "%")
            .style("height", "100%")
            .style("z-index", "1")
        
        // Apply custom styles to year lines if provided
        if (this.styles.yearLine) {
            Object.keys(this.styles.yearLine).forEach(key => {
                yearLines.style(key, this.styles.yearLine[key]);
            });
        }

        // Bars that cover so short a time that the years alone say little. The year they start in has no mark of its own, since its first day lies before them, so it stands at their beginning, unless the following year begins right there. Between the years stand months: every month, every third or every sixth, whichever has room for its name. January is the mark of its year, and a month that would lie under the year at the beginning is left out.
        if (this.showMonths && containerWidth > 0 && diffDays > 0) {
            var startLabelWidth = 40;
            var followingYearLeft = (new Date(startYear + 1, 0, 1) - this.minDate) / oneDay / diffDays;
            var showStartYear = followingYearLeft * containerWidth >= startLabelWidth;
            if (showStartYear) {
                yearTimeline.append("div")
                    .attr("class", "yearLabel")
                    .style("position", "absolute")
                    .style("left", "0")
                    .style("top", "3px")
                    .text(startYear);
            }

            var monthWidth = containerWidth / (diffDays / 30.44);
            var monthStep = [1, 3, 6].find(step => step * monthWidth >= 60);
            var months = [];
            if (monthStep) {
                var monthLocale = document.documentElement.lang || undefined;
                for (var monthYear = startYear; monthYear <= endYear; monthYear++) {
                    for (var month = monthStep; month < 12; month += monthStep) {
                        var firstDayOfMonth = new Date(monthYear, month, 1);
                        var monthLeft = (firstDayOfMonth - this.minDate) / oneDay / diffDays;
                        // Inside the bars, with room for the name before they end
                        if (monthLeft <= 0 || (1 - monthLeft) * containerWidth < 30) {
                            continue;
                        }
                        if (showStartYear && monthLeft * containerWidth < startLabelWidth) {
                            continue;
                        }
                        months.push({
                            leftPercent: 100 * monthLeft,
                            label: firstDayOfMonth.toLocaleDateString(monthLocale, { month: 'short' })
                        });
                    }
                }
            }

            yearTimeline.selectAll(".monthLabel")
                .data(months)
                .enter()
                .append("div")
                .attr("class", "yearLabel monthLabel")
                .style("position", "absolute")
                .style("left", d => d.leftPercent + "%")
                .style("top", "3px")
                .style("padding-left", "4px")
                .style("white-space", "nowrap")
                .text(d => d.label);

            yearLinesContainer.selectAll(".monthLine")
                .data(months)
                .enter()
                .append("div")
                .attr("class", "monthLine")
                .style("left", d => d.leftPercent + "%");
        }

        // Line 3: Electoral period timeline (fixed height, always visible)
        if (willShowElectoralPeriods) {
            var electoralPeriodTimeline = timelineWrapper.append("div")
                .attr("class", "electoralPeriodTimeline")
                .style("width", "100%")
                .style("height", "30px") // Fixed height
                .style("position", "relative");

            // Create SVG container for curly braces
            var svgContainer = electoralPeriodTimeline.append("svg")
                .style("width", "100%")
                .style("height", "19px")
                .style("position", "absolute")
                .style("top", "-2px")
                .style("left", "0")
                .style("pointer-events", "none");

            // Process each electoral period
            drawableElectoralPeriods.forEach(period => {
                var ep = period.ep;
                var startDate = new Date(period.dateStart);
                var endDate = period.dateEnd ? new Date(period.dateEnd) : null;
                var isCurrentPeriod = !endDate; // Current period has no end date
                
                // Calculate positions
                var startDays = Math.round(Math.abs((this.minDate - startDate) / oneDay));
                var startPercent = Math.max(0, Math.min(100, 100 * (startDays / diffDays)));
                
                var endPercent, midPercent;
                if (isCurrentPeriod) {
                    endPercent = 100; // Extend to end of timeline
                    midPercent = startPercent + ((100 - startPercent) / 2);
                } else {
                    var endDays = Math.round(Math.abs((this.minDate - endDate) / oneDay));
                    endPercent = Math.max(0, Math.min(100, 100 * (endDays / diffDays)));
                    midPercent = (startPercent + endPercent) / 2;
                }
                
                // Only render if the period is visible in the timeline
                if (startPercent <= 100) {
                    // Get actual container width and convert percentages to pixels
                    var containerWidth = electoralPeriodTimeline.node().clientWidth;
                    var startX = (startPercent / 100) * containerWidth;
                    var endX = (endPercent / 100) * containerWidth;
                    
                    // Create appropriate path based on period type
                    var pathData;
                    if (isCurrentPeriod) {
                        pathData = this.createCurrentPeriodPath(startX, endX);
                    } else {
                        pathData = this.createCurlyBracePath(startX, endX);
                    }
                    
                    var path = svgContainer.append("path")
                        .attr("d", pathData)
                        .attr("fill", "none");
                    
                    // Add dashed style for current period
                    if (isCurrentPeriod) {
                        path.attr("stroke-dasharray", "3,2");
                    }
                    
                    // Check if current period is wide enough to show label (150px minimum)
                    var currentPeriodWidth = endX - startX;
                    var showCurrentPeriodLabel = !isCurrentPeriod || currentPeriodWidth >= 150;
                    
                    // Add label below the brace (only if wide enough for current period)
                    if (showCurrentPeriodLabel) {
                        var label = electoralPeriodTimeline.append("div")
                            .attr("class", "electoralPeriodLabel")
                            .style("position", "absolute")
                            .style("bottom", "0px")
                            .style("white-space", "nowrap")
                            .html(ep.attributes.number + ". <span class='d-md-none'>" + localizedLabels.electoralPeriodShort + "</span><span class='d-none d-md-inline'>" + localizedLabels.electoralPeriod + "</span>");
                        
                        // Position label differently for current period
                        if (isCurrentPeriod) {
                            label.style("right", "0px")
                                 .style("transform", "none");
                        } else {
                            label.style("left", midPercent + "%")
                                 .style("transform", "translateX(-50%)");
                        }
                    }
                }
            });
        }

        // The window of the bars was emptied out of the container with the rest
        if (this.windowMarker) {
            this.container.appendChild(this.windowMarker);
        }
    };

    /**
     * Give the bars a window of their own: an element that lies on them and is put back whenever they are drawn again, which empties the container.
     *
     * @param {HTMLElement} marker The .timelineWindow element
     */
    TimelineViz.prototype.attachWindow = function(marker) {
        this.windowMarker = marker;
        this.container.appendChild(marker);
    };

    /**
     * Place a window on the bars: the days a timeline view of the results has in view, which makes the bars the mini map of that timeline. A day lies where its bar does, the share of the days between the first and the last date of the bars.
     *
     * @param {HTMLElement} marker The .timelineWindow element, positioned against the top left corner of the bars
     * @param {Array|null} range The first and the last day, [YYYY-MM-DD, YYYY-MM-DD], or null to hide the window
     */
    TimelineViz.prototype.placeWindow = function(marker, range) {
        if (!range) {
            marker.hidden = true;
            return;
        }
        var oneDay = 24 * 60 * 60 * 1000;
        var minDate = this.minDate;
        var days = Math.round(Math.abs((minDate - this.maxDate) / oneDay));
        var share = function(day) {
            return Math.max(0, Math.min(1, Math.round((new Date(day) - minDate) / oneDay) / (days || 1)));
        };
        var left = share(range[0]), right = share(range[1]);
        marker.style.left = (100 * left) + '%';
        marker.style.width = (100 * (right - left)) + '%';
        marker.hidden = false;
    };

    /**
     * The electoral periods that can be drawn, each with the dates it is drawn from.
     *
     * A period needs its start date. The last one may have no end date: it is the current period and runs to the end of the timeline. Another period without an end date ends where the following one starts. A period whose dates are missing is left out, the others are drawn.
     *
     * Periods of more than one parliament overlap, so none are drawn then.
     *
     * @returns {Array} [{ ep, dateStart, dateEnd }], dateEnd null for the current period, in the order of their numbers
     */
    TimelineViz.prototype.getDrawableElectoralPeriods = function() {
        if (!this.electoralPeriods || !Array.isArray(this.electoralPeriods) || this.electoralPeriods.length === 0) {
            return [];
        }

        var parliaments = new Set();
        this.electoralPeriods.forEach(function(ep) {
            if (ep.attributes && ep.attributes.parliament) {
                parliaments.add(ep.attributes.parliament);
            }
        });
        if (parliaments.size !== 1) {
            return [];
        }

        var sortedPeriods = this.electoralPeriods.filter(function(ep) {
            return !!ep.attributes;
        }).sort(function(a, b) {
            return (a.attributes.number || 0) - (b.attributes.number || 0);
        });

        var drawable = [];
        sortedPeriods.forEach(function(ep, i) {
            var dateStart = ep.attributes.dateStart || null;
            if (!dateStart) {
                return;
            }
            var dateEnd = ep.attributes.dateEnd || null;
            if (!dateEnd && i < sortedPeriods.length - 1) {
                dateEnd = sortedPeriods[i + 1].attributes.dateStart || null;
                if (!dateEnd) {
                    return;
                }
            }
            drawable.push({ ep: ep, dateStart: dateStart, dateEnd: dateEnd });
        });

        return drawable;
    };

    /**
     * Create SVG path data for a horizontal curly brace
     * 
     * @param {number} startX - Start position in pixels
     * @param {number} endX - End position in pixels  
     * @param {number} containerWidth - Container width in pixels
     * @param {number} containerHeight - Container height in pixels
     * @returns {string} SVG path data
     */
    TimelineViz.prototype.createCurlyBracePath = function(startX, endX) {
        var totalWidth = endX - startX;
        
        // Ensure minimum width for visibility
        if (totalWidth < 20) {
            var expansion = (20 - totalWidth) / 2;
            startX = Math.max(0, startX - expansion);
            endX = endX + expansion; // Don't limit to container, SVG will handle overflow
            totalWidth = endX - startX;
        }
        
        var curveSize = 7; // Curve size in pixels
        var y = 3; // Starting y position
        var midX = startX + (totalWidth / 2); // Exact middle point
        
        // Create path ensuring it spans from startX to endX exactly
        var path = "M" + startX + " " + y + 
                   " c0 " + curveSize + " " + curveSize + " " + curveSize + " " + curveSize + " " + curveSize +
                   " H" + (midX - curveSize) + // Absolute horizontal to middle-left
                   " s" + curveSize + " 0 " + curveSize + " " + curveSize +
                   " c0 -" + curveSize + " " + curveSize + " -" + curveSize + " " + curveSize + " -" + curveSize +
                   " H" + (endX - curveSize) + // Absolute horizontal to end-left
                   " s" + curveSize + " 0 " + curveSize + " -" + curveSize;
        
        return path;
    };

    /**
     * Create SVG path data for current electoral period (starts like curly brace, continues as straight line)
     * 
     * @param {number} startX - Start position in pixels
     * @param {number} endX - End position in pixels (container width)
     * @returns {string} SVG path data
     */
    TimelineViz.prototype.createCurrentPeriodPath = function(startX, endX) {
        var curveSize = 7; // Same curve size as regular curly braces
        var y = 3; // Same starting y position as regular curly braces
        
        // Create path that starts like a curly brace but continues as straight line
        var path = "M" + startX + " " + y + 
                   " c0 " + curveSize + " " + curveSize + " " + curveSize + " " + curveSize + " " + curveSize +
                   " H" + endX; // Continue straight to the end
        
        return path;
    };

    /**
     * Set up resize handler to recalculate curly braces and the months that have room on window resize
     */
    TimelineViz.prototype.setupResizeHandler = function() {
        var self = this;
        var resizeTimeout;
        var isResizing = false;
        
        window.addEventListener('resize', function() {
            // Hide curly braces immediately when resize starts
            if (!isResizing && self.container && (self.showElectoralPeriods || self.showMonths)) {
                isResizing = true;
                var svgContainer = self.container.querySelector('svg');
                if (svgContainer) {
                    svgContainer.style.opacity = '0';
                }
            }
            
            // Debounce resize events to avoid excessive recalculations
            clearTimeout(resizeTimeout);
            resizeTimeout = setTimeout(function() {
                if (self.container && (self.showElectoralPeriods || self.showMonths)) {
                    self.render();
                    // Show curly braces again after re-render
                    var svgContainer = self.container.querySelector('svg');
                    if (svgContainer) {
                        svgContainer.style.opacity = '1';
                    }
                }
                isResizing = false;
            }, 100);
        });
    };

    // Expose the TimelineViz class to the global scope
    window.TimelineViz = TimelineViz;
    
    /**
     * Calculate minimum date from electoral periods data
     * This replaces the server-side calculation to avoid extra database requests
     * 
     * @param {Array} electoralPeriods Electoral periods data from API response
     * @param {string} fallbackDate Fallback date string if no electoral periods available
     * @returns {Date} The calculated minimum date
     */
    window.calculateTimelineMinDate = function(electoralPeriods, fallbackDate) {
        fallbackDate = fallbackDate || "2009-10-01";
        
        if (!electoralPeriods || !Array.isArray(electoralPeriods) || electoralPeriods.length === 0) {
            return new Date(fallbackDate);
        }
        
        var minDate = null;
        for (var i = 0; i < electoralPeriods.length; i++) {
            var ep = electoralPeriods[i];
            if (ep.attributes && ep.attributes.dateStart) {
                var startDate = ep.attributes.dateStart;
                if (minDate === null || startDate < minDate) {
                    minDate = startDate;
                }
            }
        }
        
        return new Date(minDate || fallbackDate);
    };
    
    /**
     * The window on the bars of an entity page (renderFilteredResultTimeline): the days the timeline view of a result list of that page has in view. A page has several lists, one per tab, and each may be shown as a timeline, so the days are kept per list and the window shows those of the list that is in view.
     */
    var resultTimelineWindow = { viz: null, marker: null, ranges: {} };

    function placeResultTimelineWindow() {
        if (!resultTimelineWindow.viz || !resultTimelineWindow.marker) {
            return;
        }
        var range = null;
        Object.keys(resultTimelineWindow.ranges).forEach(function(source) {
            var list = document.querySelector(source);
            if (!range && list && list.offsetParent !== null) {
                range = resultTimelineWindow.ranges[source];
            }
        });
        resultTimelineWindow.viz.placeWindow(resultTimelineWindow.marker, range);
    }

    /**
     * Called by the result lists of the page (updateMediaList in media-results.js) with the days their timeline shows, and with nulls when the timeline is gone.
     *
     * @param {string} source The selector of the container of the list
     * @param {string|null} from The first day, YYYY-MM-DD
     * @param {string|null} to The last day
     */
    window.updateResultTimelineWindow = function(source, from, to) {
        if (from && to) {
            resultTimelineWindow.ranges[source] = [from, to];
        } else {
            delete resultTimelineWindow.ranges[source];
        }
        placeResultTimelineWindow();
    };

    // Another tab, another list
    document.addEventListener('shown.bs.tab', placeResultTimelineWindow);

    /**
     * The first and the last day of one electoral period, for bars that show that period alone.
     *
     * A period without a start date starts on its first day with speeches. A period without an end date ends where the following one starts; the last period is the current one and runs until today, and one whose following period has no start date ends on its last day with speeches.
     *
     * @param {Array} electoralPeriods Electoral periods data from API response
     * @param {string} id The id of the period
     * @param {Array} timelineData The days with speeches, [{ date, count }]
     * @returns {Object|null} { minDate, maxDate }, or null when the period is not among the given ones
     */
    function getElectoralPeriodRange(electoralPeriods, id, timelineData) {
        var sortedPeriods = (Array.isArray(electoralPeriods) ? electoralPeriods : []).filter(function(ep) {
            return !!ep.attributes;
        }).sort(function(a, b) {
            return (a.attributes.number || 0) - (b.attributes.number || 0);
        });
        var index = -1;
        sortedPeriods.forEach(function(ep, i) {
            if (ep.id === id) {
                index = i;
            }
        });
        if (index === -1) {
            return null;
        }

        var days = timelineData.map(function(item) {
            return item.date;
        }).sort();
        var isLast = index === sortedPeriods.length - 1;
        var dateStart = sortedPeriods[index].attributes.dateStart || days[0] || null;
        var dateEnd = sortedPeriods[index].attributes.dateEnd
            || (isLast ? null : sortedPeriods[index + 1].attributes.dateStart || days[days.length - 1])
            || null;
        if (!dateStart || (!dateEnd && !isLast)) {
            return null;
        }

        return { minDate: new Date(dateStart), maxDate: dateEnd ? new Date(dateEnd) : new Date() };
    }

    /**
     * Renders a filtered result timeline based on the provided selector
     * The element matching the selector must have data-filter-key and data-filter-value attributes
     *
     * @param {string} selector - CSS selector for the container element
     * @param {Object} options - Optional configuration options
     * @param {boolean} options.showElectoralPeriods - Whether to show electoral periods timeline
     * @param {string} options.electoralPeriod - The id of an electoral period: the bars show that period alone, from its first to its last day, with the year it starts in at their beginning, months between the years and no electoral periods below them
     */
    window.renderFilteredResultTimeline = function(selector, options) {
        options = options || {};
        var showElectoralPeriods = options.showElectoralPeriods || false;
        // Get the container element using the selector
        var containerElement = document.querySelector(selector);
        
        if (!containerElement) {
            console.error('Container element not found with selector: ' + selector);
            return;
        }
        
        // Get filter key and value from the container element's data attributes
        var filterKey = containerElement.getAttribute('data-filter-key');
        var filterValue = containerElement.getAttribute('data-filter-value');
        
        if (!filterKey || !filterValue) {
            console.error('Container element is missing required data attributes: data-filter-key and data-filter-value');
            return;
        }
        
        // Initialize timeline visualization
        var timelineViz = null;
        
        // Fetch data from the API
        var xhr = new XMLHttpRequest();
        xhr.open('GET', config.dir.root + '/api/v1/search/media/?' + filterKey + '=' + filterValue, true);
        
        xhr.onload = function() {
            if (xhr.status === 200) {
                var response = JSON.parse(xhr.responseText);
                
                if (response && response.meta && response.meta.requestStatus === 'success') {
                    // Process the data for the timeline
                    var daysData = {};
                    
                    // Get days data from the appropriate location in the response
                    if (response.meta && response.meta.attributes && response.meta.attributes.days) {
                        daysData = response.meta.attributes.days;
                    } else if (response.data && response.data.attributes && response.data.attributes.days) {
                        daysData = response.data.attributes.days;
                    } else if (response.data && response.data.days) {
                        daysData = response.data.days;
                    } else if (response.data && response.data.attributes && response.data.attributes.resultsPerDay) {
                        daysData = response.data.attributes.resultsPerDay;
                    } else if (response.data && Array.isArray(response.data)) {
                        // Group media items by date
                        var mediaByDate = {};
                        
                        for (var i = 0; i < response.data.length; i++) {
                            var mediaItem = response.data[i];
                            var date = '';
                            
                            // Extract date from the media item
                            if (mediaItem.attributes && mediaItem.attributes.date) {
                                date = mediaItem.attributes.date.split('T')[0]; // Get just the date part
                            } else if (mediaItem.attributes && mediaItem.attributes.startDate) {
                                date = mediaItem.attributes.startDate.split('T')[0]; // Get just the date part
                            }
                            
                            if (date) {
                                if (!mediaByDate[date]) {
                                    mediaByDate[date] = 0;
                                }
                                mediaByDate[date]++;
                            }
                        }
                        
                        daysData = mediaByDate;
                    }
                    
                    var timelineData = [];
                    
                    // Process each day's data
                    for (var day in daysData) {
                        var count = 0;
                        
                        // Handle different possible structures
                        if (typeof daysData[day] === 'object' && daysData[day].doc_count !== undefined) {
                            count = daysData[day].doc_count;
                        } else if (typeof daysData[day] === 'number') {
                            count = daysData[day];
                        }
                        
                        // Format the date to ensure it can be parsed by JavaScript's Date constructor
                        var formattedDate = day;
                        if (!/^\d{4}-\d{2}-\d{2}$/.test(day)) {
                            // If the date is not in the expected format, try to convert it
                            var dateParts = day.split(/[-T]/);
                            if (dateParts.length >= 3) {
                                formattedDate = dateParts[0] + '-' + dateParts[1] + '-' + dateParts[2];
                            }
                        }
                        
                        timelineData.push({
                            date: formattedDate,
                            count: count
                        });
                    }
                    
                    // Function to initialize timeline with or without electoral periods
                    function initializeTimeline(electoralPeriodsData) {
                        try {
                            // The bars of one electoral period show that period alone, the others every period up to today
                            var periodRange = options.electoralPeriod ? getElectoralPeriodRange(electoralPeriodsData, options.electoralPeriod, timelineData) : null;
                            var dynamicMinDate = periodRange ? periodRange.minDate : calculateTimelineMinDate(electoralPeriodsData);
                            var dynamicMaxDate = periodRange ? periodRange.maxDate : new Date();
                            // Where the first electoral periods have no dates, the bars start at the first day that has speeches. No day with speeches lies outside the bars
                            timelineData.forEach(function(item) {
                                var day = new Date(item.date);
                                if (day < dynamicMinDate) {
                                    dynamicMinDate = day;
                                }
                                if (day > dynamicMaxDate) {
                                    dynamicMaxDate = day;
                                }
                            });

                            timelineViz = new TimelineViz({
                                container: containerElement,
                                data: timelineData,
                                minDate: dynamicMinDate,
                                maxDate: dynamicMaxDate,
                                showElectoralPeriods: showElectoralPeriods && !periodRange,
                                showMonths: !!periodRange,
                                electoralPeriods: electoralPeriodsData || []
                            });
                        } catch (error) {
                            console.error('Error initializing TimelineViz:', error);
                        }

                        // The window of the timeline view lies on the bars
                        if (timelineViz) {
                            var windowMarker = document.createElement('div');
                            windowMarker.className = 'timelineWindow';
                            windowMarker.hidden = true;
                            timelineViz.attachWindow(windowMarker);
                            resultTimelineWindow.viz = timelineViz;
                            resultTimelineWindow.marker = windowMarker;
                            placeResultTimelineWindow();
                        }
                        
                        // Hide the loading indicator if it exists
                        var loadingIndicator = containerElement.querySelector('.loadingIndicator');
                        if (loadingIndicator) {
                            loadingIndicator.style.display = 'none';
                        }
                    }

                    // Get electoral periods from media search response if available
                    var electoralPeriodsData = [];
                    if ((showElectoralPeriods || options.electoralPeriod) && response.meta && response.meta.attributes && response.meta.attributes.electoralPeriods) {
                        electoralPeriodsData = response.meta.attributes.electoralPeriods;
                    }
                    
                    initializeTimeline(electoralPeriodsData);
                }
            }
        };
        
        xhr.onerror = function() {
            console.error('Error fetching timeline data');
            var loadingIndicator = containerElement.querySelector('.loadingIndicator');
            if (loadingIndicator) {
                loadingIndicator.style.display = 'none';
            }
        };
        
        xhr.send();
    };
})(); 