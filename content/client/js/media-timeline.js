/**
 * The Timeline view of a speech result list.
 *
 * The speeches of a result list as stacks of cards along a time axis: time runs from left to right, the speeches of a group fill one column after the other, and the name of the group stands on the axis above its first column. What a group is depends on the list (options.unit): a sitting day or, when the list is sorted by topic, an agenda item, whose name carries the day and the time its first speech began. A list that lies within a session or an agenda item has a smaller unit: its groups are the hours of the sitting or, within an agenda item, the speeches themselves, each a column of its own under the time it began. The name of such a group is a time of day, and the day stands before it at the first group and wherever a new day begins. A time of day has a clock in front of it. The server names the group of a card within its day on the card (data-group, content/components/result-grid-item.php). The cards are the platform's `.resultItem`, as the server rendered them.
 *
 * The band is scrolled sideways (swipe, trackpad, a drag with the mouse, the arrow keys, Home and End) and comes to rest with a column in the middle. It runs across the whole window: at full strength in the column of the page that holds the list, fading towards the edges of that column and faint outside it. At an end of the timeline the first or the last column stands at the edge of the column of the page, and there is no fade at that edge. Where the list asks for it (options.fisheye, the search results), the column in the middle has its full size — on a wide screen the one before and the one after it too — and the columns beside them are drawn smaller and closer together the further away they are (fx), like a fisheye; everywhere else, and for readers who asked for reduced motion, all columns have one size. At the two ends of the timeline the column that is in the middle elsewhere moves to the edge of the column of the page, so that the band is filled there too. The full size has only one side to go to there, so it reaches further on that side: as many columns as the screen has room for, up to four, have their full size at an end (plateauAt).
 *
 * A result list arrives a page at a time. The timeline starts with the first page and asks for the next one (options.loadPage) when the middle comes near the end at which the list goes on: the right end for an ascending sort, the left end for a descending one, where the older speeches are added in front of those already there. The card in the middle stays where it is when the timeline is laid out again.
 *
 * The band is a scroll container whose content (.speechTimelineView) is sticky: it stays in place while the container scrolls, and this script places every column in it from the scroll position, so nothing moves against anything else between two frames. Only the columns in view are in the page.
 *
 * content/client/js/media-results.js creates one timeline per result list with OptvMediaTimeline.create() and ends it with .destroy().
 */
(function (window, document) {
	"use strict";

	const GAP = 12;            // between the cards of a column and between the columns of a group
	const GROUP_GAP = 32;      // between two groups
	const AXIS = 28;           // the height of the axis: the name of a group above the rule (keep in sync with style.css)
	const AXIS_GAP = 12;       // between the rule and the first card
	const NAME_GAP = 14;       // between the name of a group and the start of the next group
	const NAME_MIN = 90;       // a name that does not fit is cut off, and left out where it has less room than this
	const FOOT = 10;           // below the highest stack
	const CARD = 320;          // the width of a column; less where the column of the page is narrow
	const CARD_MIN = 220;
	const PEEK = 104;          // what the column of the page keeps free beside a card, for the columns before and after it
	const PHONE = window.matchMedia("(max-width: 767px)"); // the layout of a phone (keep in sync with style.css): a card takes nearly the width of the screen, and little shows of the columns beside it
	const PHONE_CARD = 400;
	const PHONE_PEEK = 32;
	const PLATEAU = 24;        // how far from the middle a column keeps its full size
	const WIDE = 1100;         // the width of the column of the page from which three columns have their full size, not one
	const END_FULL = 4;        // at an end of the timeline, at most this many columns have their full size
	const END_REST = 150;      // and at least this much of the window is left to the smaller columns beside them
	const EDGE_SCALE = 0.78;   // the size of a column at the edge of the column of the page, where one column has its full size
	const MIN_SCALE = 0.22;    // and the least size, far outside
	const STEP = 4;            // the step of the table of the effect, in pixels
	const REACH = 9000;        // how far from the middle the table goes
	const AHEAD = 2;           // the next page is asked for when less than this many widths of the window are left before the end
	const RETRY = 5000;        // how long a page that failed to load is left alone, in milliseconds
	const CALM = window.matchMedia("(prefers-reduced-motion: reduce)");

	// The first item of a sorted list whose value is not below x
	function lowerBound(list, value, x) {
		let lo = 0, hi = list.length;
		while (lo < hi) {
			const mid = (lo + hi) >> 1;
			if (value(list[mid]) < x) { lo = mid + 1; } else { hi = mid; }
		}
		return lo;
	}

	/**
	 * Draw the timeline in rootEl, the `.speechTimeline` element of a result list, which holds the cards of the first page in the order of the list.
	 *
	 * @param {HTMLElement} rootEl
	 * @param {object} options
	 *        order     "asc" or "desc": the order of the list. A descending list starts at the right end of the timeline.
	 *        pages     The number of pages the list has.
	 *        loadPage  function (page) returning a Promise of the cards of that page, in the order of the list.
	 *        onRange   function (from, to), called with the first and the last day (YYYY-MM-DD) the column of the page shows, whenever they change.
	 *        fisheye   true to draw the columns smaller the further they are from the middle. Without it all columns have their full size.
	 *        unit      What a group is: "day" (a sitting day, the default), "topic" (an agenda item), "hour" or "speech". The server names the groups to match (data-group); with "speech" every card is a group, whatever its name.
	 * @return {object} { destroy }
	 */
	function create(rootEl, options) {
		const order = options.order === "desc" ? "desc" : "asc";
		const unit = ["topic", "hour", "speech"].includes(options.unit) ? options.unit : "day";
		const listeners = new AbortController();
		const signal = listeners.signal;

		let pages = options.pages || 1;
		let page = 1;              // the last page that is there
		let loading = false;
		let retryAt = 0;
		let dead = false;

		let entries = [];          // the speeches from the oldest to the newest
		const known = new Set();   // their ids: a list that grows while it is read hands a speech out twice
		let L = null;              // the layout: columns, groups, the length of the timeline
		let M = null;              // the measures of the band
		let cardW = CARD;
		let effect = null;         // the table of the effect
		let raf = 0, coast = 0;
		let drag = null;
		let range = ["", ""];
		const colEls = new Map();
		const labelEls = new Map();

		const toEntry = el => ({ el, id: el.getAttribute("data-speech-id") || "", group: el.getAttribute("data-group") || "", date: el.getAttribute("data-date") || "", time: el.getAttribute("data-time") || "", h: 0, w: 0 });

		function add(cards) {
			const fresh = cards.map(toEntry).filter(entry => !known.has(entry.id));
			fresh.forEach(entry => known.add(entry.id));
			entries = order === "desc" ? fresh.reverse().concat(entries) : entries.concat(fresh);
		}

		// ---------- The page ----------

		const first = Array.from(rootEl.children).filter(el => el.classList.contains("resultItem"));
		rootEl.innerHTML = `
			<div class="speechTimelineStage">
				<div class="speechTimelineScroll" tabindex="0" role="region">
					<div class="speechTimelineWorld">
						<div class="speechTimelineView"><div class="speechTimelineAxis" aria-hidden="true"></div><div class="speechTimelineCols"></div><div class="speechTimelineLoading" hidden><div class="workingSpinner"></div></div></div>
						<div class="speechTimelineSnaps" aria-hidden="true"></div>
					</div>
				</div>
			</div>
			<div class="speechTimelineMeasure" aria-hidden="true"></div>`;
		const [stage, scroller, world, view, axisEl, colsEl, loadingEl, snapsEl, measureEl] =
			["Stage", "Scroll", "World", "View", "Axis", "Cols", "Loading", "Snaps", "Measure"].map(name => rootEl.querySelector(".speechTimeline" + name));
		scroller.setAttribute("aria-label", rootEl.getAttribute("data-label") || "");
		add(first);

		// ---------- The effect ----------

		// The size of a column at the distance u past the part of the middle that has its full size
		const scaleAt = u => Math.max(MIN_SCALE, Math.exp(-u / (effect.span / (1 - EDGE_SCALE))));

		// How far from the middle the full size has to reach to take in n columns beside the one in the middle, whether or not groups end between them
		const fullReach = n => PLATEAU + n * (cardW + GAP) + Math.max(0, n - 1) * (GROUP_GAP - GAP);

		// The columns that have their full size at an end of the timeline: as many as stand in the column of the page beside each other, counted from where the last one stands there (M.first, M.last), while the window still has room for smaller ones
		function fullAtEnd() {
			const margin = Math.min(M.left, M.W - M.left - M.width);
			let count = END_FULL;
			for (; count > 1; count--) {
				const need = cardW + (count - 1) * (cardW + GROUP_GAP);
				if (need <= M.width && margin + M.width - need >= END_REST) { break; }
			}
			return count;
		}

		// The table of the effect: where a column at the distance u stands, which is the sum of the sizes before it. The part of the middle in which a column has its full size (plateau) holds the column in the middle or, where the column of the page is wide, also the one before and the one after it, whether or not a group ends between them. At an end of the timeline it reaches further on the side the timeline goes on at (end). The sizes beyond it fall as they do beyond a single column, so every column there is one size larger
		function buildEffect() {
			const plateau = fullReach(M.width >= WIDE ? 1 : 0);
			effect = { flat: !options.fisheye || CALM.matches, plateau, end: Math.max(plateau, fullReach(fullAtEnd() - 1)), span: Math.max(60, M.half - PLATEAU), places: null };
			if (effect.flat) { return; }
			const n = REACH / STEP;
			const places = new Float32Array(n + 1);
			for (let i = 1; i <= n; i++) { places[i] = places[i - 1] + scaleAt((i - 0.5) * STEP) * STEP; }
			effect.places = places;
		}

		// A place of the timeline at the distance d from the middle: where it stands on the screen (off, from the middle) and the size of a column there. P says how far the full size reaches before and after the middle (plateauAt)
		function fx(d, P) {
			const a = Math.abs(d), full = d < 0 ? P.before : P.after;
			if (effect.flat || a <= full) { return { off: d, scale: 1 }; }
			const u = Math.min(a - full, REACH - STEP);
			const i = Math.floor(u / STEP), rest = u / STEP - i;
			const off = full + effect.places[i] + (effect.places[i + 1] - effect.places[i]) * rest;
			return { off: d < 0 ? -off : off, scale: scaleAt(u) };
		}

		// The distance on the timeline that is drawn at the distance o on the screen, on a side on which the full size reaches as far as full
		function reach(o, full) {
			if (effect.flat || o <= full) { return o; }
			const places = effect.places, want = o - full;
			let lo = 0, hi = places.length - 1;
			if (places[hi] <= want) { return full + REACH; }
			while (hi - lo > 1) {
				const mid = (lo + hi) >> 1;
				if (places[mid] < want) { lo = mid; } else { hi = mid; }
			}
			return full + (lo + (want - places[lo]) / (places[hi] - places[lo] || 1)) * STEP;
		}

		// ---------- Layout ----------

		// The band reaches from the left to the right edge of the window, and knows where the column of the page lies in it
		function measures() {
			const full = document.documentElement.clientWidth;
			const box = rootEl.getBoundingClientRect();
			cardW = PHONE.matches
				? Math.round(Math.max(CARD_MIN, Math.min(PHONE_CARD, box.width - PHONE_PEEK)))
				: Math.round(Math.max(CARD_MIN, Math.min(CARD, box.width - PEEK)));
			// The band fades towards the edges of the column of the page, but not over the card in the middle
			const fade = Math.round(Math.max(0, Math.min(110, box.width * 0.16, (box.width - cardW) / 2)));
			stage.style.height = "";
			stage.style.marginLeft = `${-box.left}px`;
			stage.style.width = `${full}px`;
			stage.style.setProperty("--speech-timeline-left", `${box.left}px`);
			stage.style.setProperty("--speech-timeline-right", `${box.left + box.width}px`);
			view.style.width = `${full}px`;
			rootEl.style.setProperty("--speech-timeline-card", `${cardW}px`);
			const mid = box.left + box.width / 2;
			M = {
				W: full, winH: window.innerHeight, left: box.left, width: box.width, mid, half: box.width / 2, fade, max: stage.clientHeight,
				// Where the middle of the effect may stand: the middle of the column, and at the two ends of the timeline where the first and the last column stand at the edges of the column
				first: Math.min(mid, box.left + cardW / 2), last: Math.max(mid, box.left + box.width - cardW / 2),
				// The fade at the two edges, as it was set last (fades)
				fadeLeft: -1, fadeRight: -1,
			};
		}

		// The height of every card at the width of a column: the cards that have none yet for this width are put in the page once, out of sight
		function measure() {
			const missing = entries.filter(entry => entry.w !== cardW);
			if (!missing.length) { return; }
			const all = document.createDocumentFragment();
			missing.forEach(entry => all.appendChild(entry.el));
			measureEl.appendChild(all);
			missing.forEach(entry => {
				entry.h = entry.el.offsetHeight;
				entry.w = cardW;
			});
			measureEl.textContent = "";
		}

		function layout() {
			measures();
			buildEffect();
			measure();
			const room = M.max - AXIS - AXIS_GAP - FOOT;
			const pitch = cardW + GAP;

			// The cards of a group fill one column after the other, each as high as the band allows. A group ends with its day; two speeches that began in the same minute are still two groups. An agenda item is named with its day and the time its first speech began; a group named by a time of day gets the day in front where the days change, and at the start
			const groups = [];
			let group = null;
			for (const entry of entries) {
				if (!group || unit === "speech" || group.key !== entry.group || group.date !== entry.date) {
					const dated = unit === "topic" || (unit !== "day" && (!group || group.date !== entry.date));
					groups.push(group = { key: entry.group, date: entry.date, time: entry.time, day: dated ? entry.date.split("-").reverse().join(".") : "", cols: [] });
				}
				let col = group.cols[group.cols.length - 1];
				if (!col || col.h + entry.h > room) { group.cols.push(col = { items: [], h: 0 }); }
				col.items.push(entry);
				col.h += entry.h + GAP;
			}

			// The places of the columns: a group takes the room of its columns
			const cols = [];
			const colOf = new Map();
			let x = 0;
			for (const g of groups) {
				g.x0 = x;
				g.cols.forEach((col, i) => {
					col.x = x + i * pitch;
					col.cx = col.x + cardW / 2;
					col.index = cols.length;
					col.items.forEach(entry => colOf.set(entry.id, col));
					cols.push(col);
				});
				g.x1 = x + g.cols.length * pitch - GAP;
				x = g.x1 + GROUP_GAP;
			}

			// The scroll position is the place of the timeline that stands in the middle of the effect, counted from the first column
			const firstX = cols[0].cx, lastX = cols[cols.length - 1].cx;
			L = { cols, groups, colOf, first: firstX, last: lastX, length: lastX - firstX };
			world.style.width = `${L.length + M.W}px`;
			snapsEl.innerHTML = cols.map(col => `<i style="left:${col.cx - firstX}px"></i>`).join("");
			// The band is as high as its highest stack
			stage.style.height = `${AXIS + AXIS_GAP + Math.max(...cols.map(col => col.h)) - GAP + FOOT}px`;
			colEls.forEach(el => el.remove());
			colEls.clear();
			labelEls.forEach(el => el.remove());
			labelEls.clear();
		}

		// The place of the timeline in the middle of the effect
		const centre = () => L.first + scroller.scrollLeft;

		// How much the place c belongs to the first and to the last column of the timeline: 1 there, falling to 0 over a stretch of the timeline
		function endsAt(c) {
			const zone = 2.5 * Math.max(1, M.mid - M.first);
			const ease = r => (r < 1 ? (1 - r) * (1 - r) : 0);
			return [ease((c - L.first) / zone), ease((L.last - c) / zone)];
		}

		// Where the middle of the effect stands on the screen when the place c is in it
		function focusAt(c) {
			const [first, last] = endsAt(c);
			return M.mid - (M.mid - M.first) * first + (M.last - M.mid) * last;
		}

		// How far the full size reaches before and after the middle of the effect when the place c is in it: as far on both sides in the middle of the timeline and, as the middle of the effect moves to the edge at an end, further on the side the timeline goes on at
		function plateauAt(c) {
			const [first, last] = endsAt(c);
			return { before: effect.plateau + (effect.end - effect.plateau) * last, after: effect.plateau + (effect.end - effect.plateau) * first };
		}

		// The fade at an edge of the column of the page when the place c is in the middle of the effect: it goes as the timeline comes to its end at that edge, where the first or the last column stands at full strength
		function fades(c) {
			const [first, last] = endsAt(c);
			const left = Math.round(M.fade * (1 - first)), right = Math.round(M.fade * (1 - last));
			if (left !== M.fadeLeft) { stage.style.setProperty("--speech-timeline-fade-left", `${M.fadeLeft = left}px`); }
			if (right !== M.fadeRight) { stage.style.setProperty("--speech-timeline-fade-right", `${M.fadeRight = right}px`); }
		}

		function nearestCol(x = centre()) {
			const i = lowerBound(L.cols, col => col.cx, x);
			if (i === 0) { return L.cols[0]; }
			if (i === L.cols.length) { return L.cols[i - 1]; }
			return x - L.cols[i - 1].cx < L.cols[i].cx - x ? L.cols[i - 1] : L.cols[i];
		}

		// ---------- Drawing ----------

		// A column of cards. The columns stand in the page in their order, whatever the order in which they came into view, so that the Tab key goes through them from left to right
		function makeCol(col) {
			const el = document.createElement("div");
			el.className = "speechTimelineCol";
			el.setAttribute("data-col", col.index);
			col.items.forEach(entry => el.appendChild(entry.el));
			const next = Array.from(colsEl.children).find(other => Number(other.getAttribute("data-col")) > col.index);
			colsEl.insertBefore(el, next || null);
			return el;
		}

		function makeLabel(group) {
			const el = document.createElement("div");
			el.className = "speechTimelineLabel";
			el.appendChild(document.createElement("i")).className = "speechTimelineTick";
			const name = el.appendChild(document.createElement("span"));
			if (unit !== "day") {
				name.append(group.day ? `${group.day} ` : "");
				name.appendChild(document.createElement("span")).className = "icon-clock-1";
			}
			name.append(unit === "topic" ? [group.time, group.key].filter(Boolean).join(" – ") : group.key);
			axisEl.appendChild(el);
			el.labelWidth = Math.ceil(name.getBoundingClientRect().width);
			return el;
		}

		function frame() {
			raf = 0;
			if (!L || dead) { return; }
			const c = centre();
			const F = focusAt(c);
			const P = plateauAt(c);
			const before = reach(F + cardW, P.before), after = reach(M.W - F + cardW, P.after);
			fades(c);

			// The columns in view
			const seen = new Set();
			for (let i = lowerBound(L.cols, col => col.cx, c - before); i < L.cols.length && L.cols[i].cx <= c + after; i++) {
				const col = L.cols[i];
				const f = fx(col.cx - c, P);
				let el = colEls.get(i);
				if (!el) { colEls.set(i, el = makeCol(col)); }
				seen.add(i);
				el.style.transform = `translate3d(${(F + f.off - cardW / 2).toFixed(1)}px,0,0) scale(${f.scale.toFixed(4)})`;
			}
			colEls.forEach((el, i) => {
				if (seen.has(i)) { return; }
				el.remove();
				colEls.delete(i);
			});

			// The names of the groups: each at the left edge of the first column of its group, as that column is drawn, with a tick on the rule. A name has the room up to the start of the next group: a longer one is cut off there, and left out where little of it would show. The name of a group that begins further left stays in view as long as it has that room
			const stick = M.left + M.fadeLeft * 0.6;
			const edge = (col, side) => {
				const f = fx(col.cx - c, P);
				return F + f.off + side * f.scale * cardW / 2;
			};
			const shown = new Set();
			for (let i = lowerBound(L.groups, group => group.x1, c - before); i < L.groups.length && L.groups[i].x0 <= c + after; i++) {
				const group = L.groups[i], next = L.groups[i + 1];
				const x0 = edge(group.cols[0], -1);
				const end = (next ? edge(next.cols[0], -1) : edge(group.cols[group.cols.length - 1], 1) + GROUP_GAP) - NAME_GAP;
				let el = labelEls.get(i);
				if (!el) { labelEls.set(i, el = makeLabel(group)); }
				shown.add(i);
				const width = Math.min(el.labelWidth, Math.floor(end - x0));
				const x = Math.max(x0, Math.min(stick, end - width));
				el.classList.toggle("hidden", width < Math.min(el.labelWidth, NAME_MIN));
				el.lastChild.style.maxWidth = width < el.labelWidth ? `${Math.max(0, width)}px` : "";
				el.style.transform = `translate3d(${x.toFixed(1)}px,0,0)`;
				el.firstChild.style.transform = `translateX(${(x0 - x).toFixed(1)}px)`;
				el.firstChild.hidden = x0 < x - 1;
			}
			labelEls.forEach((el, i) => {
				if (shown.has(i)) { return; }
				el.remove();
				labelEls.delete(i);
			});

			// While a page loads, the loading sign stands where its cards will: before the first column or after the last
			if (loading) {
				const last = L.cols[L.cols.length - 1];
				const x = order === "desc" ? F + fx(L.cols[0].x - c, P).off - 60 - GAP : F + fx(last.x + cardW - c, P).off + GAP;
				loadingEl.style.transform = `translate3d(${x.toFixed(1)}px,0,0)`;
			}

			// The days the column of the page shows
			if (options.onRange) {
				const x0 = c - reach(F - M.left, P.before), x1 = c + reach(M.left + M.width - F, P.after);
				const i = Math.min(L.cols.length - 1, lowerBound(L.cols, col => col.x + cardW, x0));
				const j = Math.max(i, lowerBound(L.cols, col => col.x, x1) - 1);
				const from = L.cols[i].items[0].date, to = L.cols[j].items[L.cols[j].items.length - 1].date;
				if (from !== range[0] || to !== range[1]) {
					range = [from, to];
					options.onRange(from, to);
				}
			}

			grow();
		}

		const redraw = () => { if (!raf) { raf = requestAnimationFrame(frame); } };

		// Lay the timeline out and draw it. The card in the middle stays where it is; a timeline that is drawn for the first time starts at the end at which the list does
		function draw() {
			if (dead || !entries.length || !rootEl.clientWidth) { return; }
			let keep = null;
			if (L) {
				const col = nearestCol();
				keep = { id: col.items[0].id, off: centre() - col.cx };
			}
			const was = scroller.scrollLeft;
			layout();
			const col = keep && L.colOf.get(keep.id);
			scroller.scrollLeft = col ? col.cx - L.first + keep.off : (order === "desc" ? L.length : 0);
			// A drag goes on from where the band is now
			if (drag) { drag.left += scroller.scrollLeft - was; }
			frame();
		}

		// ---------- Growing ----------

		// Ask for the next page when the middle comes near the end at which the list goes on
		function grow() {
			if (loading || page >= pages || Date.now() < retryAt) { return; }
			const c = centre();
			if ((order === "desc" ? c - L.first : L.last - c) > AHEAD * M.W) { return; }
			loading = true;
			loadingEl.hidden = false;
			options.loadPage(page + 1).then(cards => {
				if (dead) { return; }
				page++;
				// A page without cards is the end of the list
				if (!cards.length) { pages = page; }
				add(cards);
				loading = false;
				loadingEl.hidden = true;
				draw();
			}, () => {
				if (dead) { return; }
				loading = false;
				loadingEl.hidden = true;
				retryAt = Date.now() + RETRY;
			});
		}

		// ---------- Moving ----------

		function scrollTo(left, smooth = true) {
			scroller.scrollTo({ left, behavior: smooth && !CALM.matches ? "smooth" : "instant" });
		}

		const toCol = (col, smooth) => scrollTo(col.cx - L.first, smooth);

		scroller.addEventListener("scroll", redraw, { passive: true, signal });

		// A mouse drags the band, which runs on when it is let go and then comes to rest on a column. The band does not snap while it is dragged (class dragging). A drag that starts on a link or on text moves the band too: the browser neither drags the link away nor selects the text (style.css)
		scroller.addEventListener("dragstart", e => e.preventDefault(), { signal });
		scroller.addEventListener("pointerdown", e => {
			cancelAnimationFrame(coast);
			if (e.pointerType !== "mouse" || e.button !== 0 || !L) { return; }
			drag = { x: e.clientX, left: scroller.scrollLeft, moved: false, speed: 0, last: e.clientX, time: e.timeStamp };
		}, { signal });
		window.addEventListener("pointermove", e => {
			if (!drag) { return; }
			const dx = e.clientX - drag.x;
			if (!drag.moved && Math.abs(dx) < 5) { return; }
			if (!drag.moved) {
				drag.moved = true;
				rootEl.classList.add("dragging");
			}
			scroller.scrollLeft = drag.left - dx;
			drag.speed = 0.7 * drag.speed + 0.3 * (e.clientX - drag.last) / Math.max(1, e.timeStamp - drag.time) * 16;
			drag.last = e.clientX;
			drag.time = e.timeStamp;
		}, { signal });
		const drop = e => {
			if (!drag) { return; }
			const { moved } = drag;
			let speed = e.timeStamp - drag.time > 80 || CALM.matches ? 0 : drag.speed;
			drag = null;
			if (!moved) { return; }
			// The click that ends a drag chooses nothing
			const swallow = ev => { ev.stopPropagation(); ev.preventDefault(); };
			window.addEventListener("click", swallow, { capture: true, once: true });
			setTimeout(() => window.removeEventListener("click", swallow, true), 0);
			const run = () => {
				if (dead) { return; }
				if (Math.abs(speed) < 0.4) {
					toCol(nearestCol());
					rootEl.classList.remove("dragging");
					return;
				}
				scroller.scrollLeft -= speed;
				speed *= 0.94;
				coast = requestAnimationFrame(run);
			};
			run();
		};
		window.addEventListener("pointerup", drop, { signal });
		window.addEventListener("pointercancel", drop, { signal });

		// The links of a card that has its full size are followed: those of the columns in the middle or, where all columns have one size, of every card. A smaller card comes to the middle when it is chosen. A click with a modifier key opens a link as ever, and the buttons of a card do what they do in the grid. The click is taken on its way down to the card, ahead of the handlers of the card's own links
		scroller.addEventListener("click", e => {
			const card = e.target.closest(".resultItem");
			if (!card || !L || e.target.closest(".resultActions") || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
			const col = L.cols[Number(card.closest(".speechTimelineCol").getAttribute("data-col"))];
			const middle = nearestCol(), P = plateauAt(middle.cx), d = col.cx - middle.cx;
			if (effect.flat || (d < 0 ? -d <= P.before : d <= P.after)) { return; }
			e.preventDefault();
			e.stopPropagation();
			toCol(col);
		}, { capture: true, signal });

		// The arrow keys go from column to column, Home and End to the two ends; the Tab key brings the column of the link it reaches to the middle
		scroller.addEventListener("keydown", e => {
			if (!L || e.target.closest("a, button")) { return; }
			const col = nearestCol();
			const go = { ArrowLeft: col.index - 1, ArrowRight: col.index + 1, Home: 0, End: L.cols.length - 1 }[e.key];
			if (go === undefined) { return; }
			e.preventDefault();
			toCol(L.cols[Math.max(0, Math.min(L.cols.length - 1, go))]);
		}, { signal });
		scroller.addEventListener("focusin", e => {
			const el = e.target.closest(".speechTimelineCol");
			if (el && L && e.target.matches(":focus-visible")) { toCol(L.cols[Number(el.getAttribute("data-col"))]); }
		}, { signal });

		// The band follows the size of the window and of the column of the page: their width, and the height of the window where it changes by more than the bars of a phone's browser do. A list in a tab that is not open has no width; its timeline is drawn when the tab opens
		let timer;
		const resized = () => {
			clearTimeout(timer);
			timer = setTimeout(() => {
				if (dead || !rootEl.clientWidth) { return; }
				if (!M || document.documentElement.clientWidth !== M.W || rootEl.getBoundingClientRect().width !== M.width || Math.abs(window.innerHeight - M.winH) > 120) { draw(); }
			}, 150);
		};
		window.addEventListener("resize", resized, { signal });
		const watcher = new ResizeObserver(resized);
		watcher.observe(rootEl);
		CALM.addEventListener("change", draw, { signal });
		// Cards measured before the fonts were there have other heights
		if (document.fonts.status !== "loaded") {
			document.fonts.ready.then(() => {
				entries.forEach(entry => { entry.w = 0; });
				draw();
			});
		}

		draw();

		return {
			// End the timeline: its listeners go, and a page that is still on its way is dropped
			destroy() {
				dead = true;
				listeners.abort();
				watcher.disconnect();
				clearTimeout(timer);
				cancelAnimationFrame(raf);
				cancelAnimationFrame(coast);
			},
		};
	}

	window.OptvMediaTimeline = { create };

}(window, document));
