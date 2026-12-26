<?php
/**
 * Layout / style configuration for the meta-image renderers (OG / social card
 * images served via content/client/images/meta-image.php).
 *
 * The cards share a "header band": a fixed-height region at the top in which the
 * icon of the card's type (left, the full version, without a circle) and the
 * picture of an entity that has one (right corner) are vertically centred, and
 * the title block (title + optional subtitle or party badge) is vertically
 * centred independently. Below the band comes the abstract,
 * and a footer (speech count left, OPTV wordmark right). The dynamic layout maths
 * lives in render.php (metaImageDrawCenteredTitleBlock, metaImageWrapText, …).
 *
 * Quote images keep their own light/dark themes inline in quote.php; the light
 * theme uses the same palette as below.
 */

return [
    'canvas' => [
        'width'  => 1200,
        'height' => 630,
    ],

    // Palette — light theme. background #f9fafb, foreground #535263.
    'colors' => [
        'background'  => [249, 250, 251],
        'text'        => [83, 82, 99],
        'textMuted'   => [142, 142, 153],
        'iconBg'      => [255, 255, 255],
        'badgeBorder' => [142, 142, 153],
        'divider'     => [223, 224, 229],
        'resultLine'  => [205, 206, 213],
    ],

    'fonts' => [
        // Two weights only: "normal" text is Open Sans Light, "bold"/emphasis
        // (titles, names, the count number, the "Parliament TV" wordmark) is
        // Open Sans Regular.
        'primary' => __DIR__ . '/OpenSans-Light.ttf',   // normal text
        'bold'    => __DIR__ . '/OpenSans-Regular.ttf',  // emphasised / headings
        // The icon font, for the magnifier of the search card. WOFF2 can't be
        // rendered by GD; this TTF carries the same glyph codepoints.
        'icons'   => __DIR__ . '/../../content/client/fonts/FrameTrail_Icons/frametrail-icons.ttf',
    ],

    'logo' => [
        'path' => __DIR__ . '/optv-mark.png',
        // Compact mark (denser dome variant) — used by the quote card's bottom row.
        // The white variant is used on the dark quote theme.
        'compactPath'      => __DIR__ . '/../../content/client/images/optv-mark-compact.png',
        'compactWhitePath' => __DIR__ . '/../../content/client/images/optv-mark-compact-white.png',
    ],

    // Icon font glyph codepoints (hex), as in content/client/css/frametrail-icons.css.
    'iconCodes' => [
        'search' => 'e801', // icon-search (magnifier)
    ],

    // The full versions of the type icons, the drawings of
    // content/client/images/types/ as PNG. Each file is the square the icon is
    // drawn in; 'box' is the part of it the drawing takes (left, top, right,
    // bottom, as shares of the square), which is what a card places and scales.
    // In a round thumbnail the whole square is shown at 'circleScale', the
    // padding the web UI gives it there.
    'typeIcons' => [
        'dir'  => __DIR__ . '/types',
        'file' => [
            'person' => 'person.png', 'organisation' => 'organisation.png', 'document' => 'document.png', 'term' => 'term.png',
            'location' => 'location.png', 'event' => 'event.png', 'speech' => 'speech.png',
            'electoralPeriod' => 'electoral-period.png', 'session' => 'session.png', 'agendaItem' => 'agenda-item.png',
        ],
        'box' => [
            'person'          => [0.2297, 0.1688, 0.7703, 0.8406],
            'organisation'    => [0.1547, 0.175, 0.8453, 0.8313],
            'document'        => [0.2328, 0.1766, 0.7672, 0.8234],
            'term'            => [0.2047, 0.1562, 0.8641, 0.8141],
            'location'        => [0.2687, 0.1969, 0.7312, 0.8562],
            'event'           => [0.2297, 0.1938, 0.7703, 0.7906],
            'speech'          => [0.2, 0.1906, 0.8, 0.8344],
            'electoralPeriod' => [0.1891, 0.1187, 0.8109, 0.8203],
            'session'         => [0.2297, 0.1938, 0.7703, 0.7906],
            'agendaItem'      => [0.2297, 0.1938, 0.7703, 0.7906],
        ],
        'circleScale' => 0.78,
    ],

    // Per-entity-type thumbnail fit/position, mirroring the CSS rules in
    // content/client/css/style.css (.rounded-circle img) and the inline
    // $typeImageFit/$typeImagePosition in content/components/entity.preview*.php:
    //   - person/term/document: cover, anchored to the top (don't crop faces)
    //   - organisation: contain (whole logo), centered, scaled to 0.7 (padding)
    'thumbnailFit' => [
        'default'      => ['fit' => 'cover',   'position' => 'top'],
        'organisation' => ['fit' => 'contain', 'position' => 'center', 'scale' => 0.7],
    ],

    // Shared header band: the icon of the card's type (left) and the picture of
    // an entity that has one (right corner) are centred vertically in the band;
    // the title block is centred independently. The icon is fitted into a square
    // of iconSize and stands at the left margin; the text column begins at colX.
    'header' => [
        'marginX'       => 64,
        'bandTop'       => 52,
        'bandHeight'    => 184,
        'thumbDiameter' => 144,
        'iconSize'      => 132, // leading type icon
        'colX'          => 234, // text column left (clears the icon)
        'colRightGap'   => 44,  // gap between text column and the right thumbnail
        'nameBadgeGap'  => 34,  // gap between name and an inline party badge
        'secondaryGap'  => 10,  // gap between title and subtitle / wrapped badge
    ],

    // Footer: speech count (left) + OPTV mark & wordmark (right) over a divider.
    'footer' => [
        'baselineY'     => 578,
        'dividerY'      => 492,
        'countSize'     => 30,
        'wordmarkSize'  => 30,
        'markHeight'    => 80,
        'markTipY'      => 0.5952, // how far down the mark the tip of its play icon sits (share of the mark's height)
        'markGap'       => 28,
        'dividerExtend' => 0.22, // divider extends this fraction of the wordmark width past it (left)
    ],

    // ---- per-type layouts ----

    // person / organisation / term / document
    // Two type sizes only: the title, and one "normal" size for everything else
    // (subtitle, abstract). NB: text drawn via gd-text (metaImageDrawText) renders
    // at 0.75 × the nominal size, whereas the footer count/wordmark use raw
    // imagetttext. So to match the footer's visual 30, the gd-text body size is
    // 30 / 0.75 = 40, and the title is sized up proportionally. All text uses the
    // foreground colour; hierarchy is by weight, not size or greying.
    'entity' => [
        'fontSize' => ['title' => 56, 'subtitle' => 40, 'abstract' => 40, 'badge' => 24],
        'titleLineHeight' => 1.1,
        'titleMaxLines'   => 2,
        'abstract' => ['y' => 256, 'maxLines' => 4, 'maxChars' => 180, 'lineHeight' => 1.35],
    ],

    // media page without a quote selection (title in band, speaker + date below)
    'media' => [
        // Speaker name at the same size as the title; party badge sized up to match.
        // Below the name a 3-line "abstract" shows the start of the speech.
        'fontSize' => ['title' => 54, 'speaker' => 54, 'abstract' => 40, 'date' => 40, 'badge' => 30],
        'titleLineHeight' => 1.12,
        'titleMaxLines'   => 2,
        'speaker'  => ['y' => 228],
        'abstract' => ['y' => 308, 'maxLines' => 3, 'lineHeight' => 1.35],
    ],

    // search results: magnifier + query in the band, stylised result previews below
    'search' => [
        'iconSize'        => 60,
        'fontSize'        => ['query' => 58],
        'queryLineHeight' => 1.1,
        'queryMaxLines'   => 2,
        'queryMaxChars'   => 70,
        // 5 result previews in a row; the last is faded (more results continue).
        'results' => ['count' => 5, 'x' => 64, 'y' => 282, 'boxW' => 150, 'boxH' => 172, 'gap' => 24],
    ],

    // default / fallback (brand thumbnail + page title)
    'default' => [
        'thumbnail' => ['x' => 60, 'y' => 150, 'width' => 300, 'height' => 300],
        'textArea'  => ['x' => 410, 'width' => 730],
        'fontSize'  => ['title' => 54, 'description' => 40],
        'title'       => ['y' => 215, 'maxLines' => 3, 'lineHeight' => 1.15],
        'description' => ['y' => 385, 'maxLines' => 4, 'maxChars' => 210, 'lineHeight' => 1.35],
    ],
];
