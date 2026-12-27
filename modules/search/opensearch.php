<?php

require_once(__DIR__.'/../../vendor/autoload.php');
require_once(__DIR__.'/../../config.php');
require_once(__DIR__ .'/../../modules/utilities/entities.php');
require_once(__DIR__ .'/../../api/v1/utilities.php');
require_once(__DIR__ .'/../search-index/index-config.php');   // SEARCH_INDEX_AFFIX_* for the prefix/suffix subfields

// Debug flag - set to 1 to enable debug logging
$DEBUG_MODE = 0;

// Initialize OpenSearch client using centralized method
$ESClient = getApiOpenSearchClient();
if (is_array($ESClient) && isset($ESClient["errors"])) {
    // Handle error case - log and set to null
    error_log("Failed to initialize OpenSearch client: " . json_encode($ESClient));
    $ESClient = null;
}



/**
 * Get the default parliament key from config
 */
function getDefaultParliamentKey() {
	global $config;
	return array_key_first($config["parliament"]);
}

/**
 * Resolve a parliament config key from a request value or use the default
 */
function resolveParliamentKey($parliamentCode = null) {
	global $config;

	if ($parliamentCode === null || $parliamentCode === '') {
		return getDefaultParliamentKey();
	}

	if (isset($config["parliament"][$parliamentCode])) {
		return $parliamentCode;
	}

	foreach ($config["parliament"] as $key => $parliamentConfig) {
		if (strcasecmp($key, $parliamentCode) === 0) {
			return $key;
		}

		$suffix = $parliamentConfig['OpenSearch']['index'] ?? strtolower($key);
		if (strcasecmp($suffix, $parliamentCode) === 0) {
			return $key;
		}
	}

	return getDefaultParliamentKey();
}

/**
 * Get the OpenSearch index suffix configured for a parliament (e.g. "at")
 */
function getParliamentOpenSearchSuffix($parliamentKey = null) {
	global $config;

	$key = resolveParliamentKey($parliamentKey);
	return $config["parliament"][$key]['OpenSearch']['index'] ?? strtolower($key);
}

/**
 * Get the main speech index name for a parliament
 */
function getParliamentIndexName($parliamentKey = null) {
	return "openparliamenttv_" . getParliamentOpenSearchSuffix($parliamentKey);
}

/**
 * Get all configured speech index names for this instance
 */
function getParliamentIndices() {
	global $config;
	$indices = [];

	foreach ($config["parliament"] as $parliamentKey => $parliamentConfig) {
		$indices[] = getParliamentIndexName($parliamentKey);
	}

	return $indices;
}

/**
 * Get the statistics index name for a parliament
 */
function getStatisticsIndexName($parliamentKey = null) {
	return 'optv_statistics_' . getParliamentOpenSearchSuffix($parliamentKey);
}

/**
 * Get the OpenSearch index pattern for speech queries
 */
function getSearchIndexPattern($parliamentKey = null) {
	if ($parliamentKey !== null && $parliamentKey !== '') {
		return getParliamentIndexName(resolveParliamentKey($parliamentKey));
	}

	return implode(',', getParliamentIndices());
}

/**
 * Get the total count of documents in the OpenSearch index
 * 
 * @param string|null $parliamentKey Optional parliament key to count a single index
 * @return int The total count of documents in the index
 */
function getIndexCount($parliamentKey = null) {
	
	global $ESClient;

	try {
		$indexPattern = getSearchIndexPattern($parliamentKey);
		$return = $ESClient->count(['index' => $indexPattern]);
		$result = $return["count"];
	} catch(Exception $e) {
		//print_r($e->getMessage());
		$result = 0;
	}
	
	return $result;
}

/**
 * Search for speeches based on request parameters
 * 
 * This function translates request parameters into a search query and returns the results.
 * It handles text search, filtering, and highlighting of search results.
 * 
 * @param array $request The request parameters containing search criteria
 * @param bool $getAllResults Whether to return all results (up to 10000) or paginate
 * @return array The search results
 */
function searchSpeeches($request, $getAllResults = false) {
    require_once(__DIR__.'/../../api/v1/utilities.php');

    $ESClient = getApiOpenSearchClient();
    if (is_array($ESClient) && isset($ESClient["errors"])) {
        // Return error response if client initialization failed. The
        // "serviceAvailable" => false flag lets callers (mediaSearch) tell a
        // service outage apart from a genuine empty result set. The success
        // path returns the raw OpenSearch result and does NOT carry this key,
        // so absence must be treated as "available".
        return [
            "serviceAvailable" => false,
            "hits" => [
                "hits" => [],
                "total" => ["value" => 0],
                "totalHits" => 0
            ],
            "aggregations" => [
                "term_hits" => [
                    "buckets" => []
                ]
            ]
        ];
    }

    $data = getSearchBody($request, $getAllResults);

    // Debug output
    global $DEBUG_MODE;
    if ($DEBUG_MODE) {
        error_log("Full search body: " . json_encode($data, JSON_PRETTY_PRINT));
    }

    // Add fragment settings to get all matches. This runs even when
    // buildFinalQueryBody() left highlighting off for getAllResults, which is why
    // an all-results query still comes back with finds.
    //
    // The one exception is fields=id: that response is a bare id list, so every
    // highlighted transcript fragment OpenSearch would return is built, shipped
    // and thrown away — and at 10.000 results that is what exhausts memory.
    $skipHighlight = isset($request["fields"]) && $request["fields"] === "id";
    // Non-null when a word is answered from the prefix/suffix subfields.
    $highlightQuery = searchBuildHighlightQuery($request);
    if (!$skipHighlight) {
        if (!isset($data["highlight"])) {
            $data["highlight"] = [];
        }
        $data["highlight"]["number_of_fragments"] = 0;
        $data["highlight"]["fields"]["attributes.textContents.textHTML"] = [
            "number_of_fragments" => 0,
            "pre_tags" => ["<em>"],
            "post_tags" => ["</em>"]
        ];
        // Word beginnings / endings match on the prefix/suffix subfields, not on
        // the highlighted field: give the highlighter the equivalent wildcards.
        if ($highlightQuery !== null) {
            $data["highlight"]["fields"]["attributes.textContents.textHTML"]["highlight_query"] = $highlightQuery;
        }
    } else {
        unset($data["highlight"]);
    }

    $searchParams = array("index" => getSearchIndexPattern($request["parliament"] ?? null), "body" => $data);
    // Words from the prefix/suffix subfields are scored by how often they occur,
    // and BM25 flattens that out at high counts (79 and 91 hits differ by well
    // under 1%). With the default query_then_fetch each shard weighs the term by
    // its own statistics, a larger difference than that, so the shards' results
    // come back in blocks instead of by hit count. dfs_query_then_fetch scores all
    // shards with the same statistics, at the cost of one extra round trip.
    if ($highlightQuery !== null) {
        $searchParams["search_type"] = "dfs_query_then_fetch";
    }
    
    try {
        $results = $ESClient->search($searchParams);
        
        // Debug output
        global $DEBUG_MODE;
        if ($DEBUG_MODE) {
            error_log("Search results: " . json_encode($results, JSON_PRETTY_PRINT));
        }
    } catch(Exception $e) {
        // Debug output
        global $DEBUG_MODE;
        if ($DEBUG_MODE) {
            error_log("Search error: " . $e->getMessage());
        }
        // Return a properly structured error response. The "serviceAvailable"
        // => false flag distinguishes this query failure (e.g. OpenSearch
        // unreachable / crashed) from a genuine empty result set.
        return [
            "serviceAvailable" => false,
            "hits" => [
                "hits" => [],
                "total" => ["value" => 0],
                "totalHits" => 0
            ],
            "aggregations" => [
                "term_hits" => [
                    "buckets" => []
                ]
            ]
        ];
    }

    // cleanText is index machinery, not part of the media document: it exists so
    // significant_text has interjection-free text to rank over. It is written
    // LAST into the indexed document, so dropping it here leaves the remaining
    // keys in their original order — which matters, because asking OpenSearch to
    // exclude it instead makes it re-serialise _source and reorder every key.
    if (isset($results["hits"]["hits"])) {
        foreach ($results["hits"]["hits"] as $i => $hit) {
            unset($results["hits"]["hits"][$i]["_source"][OPTV_INDEX_ONLY_FIELD]);
        }
    }

    $resultCnt = 0;
    $findCnt = 0;
    $highlightCount = 0;

    if (isset($request["q"]) && strlen($request["q"]) >= 1) {
        if (isset($results["hits"]["hits"])) {
            foreach ($results["hits"]["hits"] as $hit) {
                $resultCnt++;
                $results["hits"]["hits"][$resultCnt-1]["finds"] = array();
                $results["hits"]["hits"][$resultCnt-1]["highlight_count"] = 0;

                // Process all highlight sections
                if (isset($hit["highlight"]["attributes.textContents.textHTML"])) {
                    foreach ($hit["highlight"]["attributes.textContents.textHTML"] as $html) {
                        if (strlen($html) > 1) {
                            $dom = new DOMDocument();
                            @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
                            $xPath = new DOMXPath($dom);
                            $elems = $xPath->query("//em");
                            $highlightCount = $elems->length;
                            $results["hits"]["hits"][$resultCnt-1]["highlight_count"] += $highlightCount;
                            
                            foreach($elems as $elem) {
                                $tmp["data-start"] = ($elem->parentNode->hasAttribute("data-start")) ? $elem->parentNode->getAttribute("data-start") : null;
                                $tmp["data-end"] = ($elem->parentNode->hasAttribute("data-end")) ? $elem->parentNode->getAttribute("data-end") : null;
                                $tmp["class"] = ($elem->parentNode->hasAttribute("class")) ? $elem->parentNode->getAttribute("class") : "";
                                $tmp["context"] = DOMinnerHTML($elem->parentNode);

                                // Only add unique finds
                                if (!in_array($tmp, $results["hits"]["hits"][$resultCnt-1]["finds"])) {
                                    $results["hits"]["hits"][$resultCnt-1]["finds"][] = $tmp;
                                    $findCnt++;
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    return $results;
}

/**
 * Look up a set of media documents by id, projected to OPTV_QUEUE_SOURCE_FIELDS.
 *
 * Stored playlists hold bare media ids, so resolving one needs a batch lookup —
 * the regular `id` request parameter is a single-value match_phrase and cannot
 * take a list. applyDefaultFilters() is applied here as well, so a speech that
 * has since been set non-public silently drops out of a playlist instead of
 * leaking through it.
 *
 * @param array       $ids        Media ids (e.g. ["DE-0200090027", …])
 * @param string|null $parliament Parliament key, or null to search every index
 * @return array|null Map of id => projected _source, or null when the search
 *                    service is unavailable (distinct from "nothing matched")
 */
function searchMediaByIds($ids, $parliament = null) {

    $ids = array_values(array_unique(array_filter(array_map('strval', (array)$ids), 'strlen')));
    if (empty($ids)) {
        return [];
    }

    $ESClient = getApiOpenSearchClient();
    if (is_array($ESClient) && isset($ESClient["errors"])) {
        return null;
    }

    $filter = ["must" => [], "should" => [], "must_not" => []];
    applyDefaultFilters($filter);
    $filter["must"][] = ["ids" => ["values" => $ids]];

    $searchParams = [
        "index" => getSearchIndexPattern($parliament),
        "body" => [
            "from" => 0,
            "size" => min(count($ids), OPTV_SEARCH_MAX_RESULT_WINDOW),
            "_source" => OPTV_QUEUE_SOURCE_FIELDS,
            "query" => ["bool" => $filter],
        ],
    ];

    try {
        $results = $ESClient->search($searchParams);
    } catch (Exception $e) {
        error_log("searchMediaByIds failed: " . $e->getMessage());
        return null;
    }

    $return = [];
    foreach ($results["hits"]["hits"] ?? [] as $hit) {
        if (isset($hit["_source"]["id"])) {
            $return[$hit["_source"]["id"]] = $hit["_source"];
        }
    }

    return $return;
}

/**
 * Get a list of media IDs from search results
 *
 * This function performs a search and extracts only the media IDs from the results.
 * It's useful when you only need the IDs without the full search results.
 *
 * @param array $request The request parameters containing search criteria
 * @return array An array containing the media IDs from the search results
 */
function getMediaIDListFromSearchResult($request) {

	global $ESClient;

	$data = getSearchBody($request, true);
	
	$searchParams = array("index" => getSearchIndexPattern($request["parliament"] ?? null), "body" => $data);
	
	try {
		$results = $ESClient->search($searchParams);
	} catch(Exception $e) {
		print_r($e->getMessage());
		$results = null;
	}

    $return = array();

    foreach ($results["hits"]["hits"] as $hit) {

        $resultInfo = array(
            "id" => $hit["_source"]["id"]
        );

        $return["results"][] = $resultInfo;

	}
	
	return $return;


}

/**
 * Enhanced autocomplete using enhanced statistics index
 * This function now delegates to the enhanced autocomplete system
 */
function searchAutocomplete($textQuery) {
    
    if (!isset($textQuery) || strlen($textQuery) <= 2 ) {
        return array();
    }
    
    require_once(__DIR__.'/../statistics/queries.php');

    try {
        $parliamentCode = resolveParliamentKey();
        $enhancedResults = statsQueryAutocomplete($textQuery, 9, null, $parliamentCode);
        
        // Transform enhanced results to match old format for backward compatibility
        $results = array();
        foreach ($enhancedResults as $result) {
            $results[] = array(
                "text" => highlightSearchTerm($result['text'], $textQuery),
                "score" => $result['frequency'],
                "freq" => $result['frequency'],
                "type" => $result['type']
            );
        }
        
        return $results;
    } catch (Exception $e) {
        error_log("Enhanced autocomplete fallback error: " . $e->getMessage());
        return array();
    }
}


/**
 * Builds an OpenSearch query body based on request parameters
 * 
 * This function constructs a complex OpenSearch query based on various request parameters.
 * It handles filtering, text search, pagination, sorting, and aggregations.
 * 
 * @param array $request The request parameters containing search criteria
 * @param bool $getAllResults Whether to return all results (up to 10000) or paginate
 * @return array The OpenSearch query body
 */
function getSearchBody($request, $getAllResults) {
    global $config;
    
    // Initialize the filter structure
    $filter = [
        "must" => [],
        "should" => [],
        "must_not" => []
    ];
    
    // Apply default filters if not including all results
    if (!isset($request["includeAll"]) || $request["includeAll"] == false) {
        applyDefaultFilters($filter);
    }
    
    // Process request parameters and build filters
    $shouldCount = processRequestParameters($request, $filter, $getAllResults);
    
    // Build the main query structure
    $query = buildQueryStructure($filter, $request, $shouldCount);
    
    // Determine sorting
    $sort = determineSorting($request);
    
    // Calculate pagination parameters
    $pagination = calculatePagination($request, $getAllResults, $config);
    
    // Build the final query body
    $data = buildFinalQueryBody($query, $sort, $pagination, $getAllResults, searchQueueFieldsRequested($request));
    
    // Add aggregations
    addAggregations($data);
    
    // Debug output
    global $DEBUG_MODE;
    if ($DEBUG_MODE) {
        error_log("Search body: " . json_encode($data, JSON_PRETTY_PRINT));
    }
    
    return $data;
}

/**
 * Apply default filters to exclude certain types of content
 * 
 * This function adds default filters to the search query, such as excluding
 * specific agenda item titles and ensuring aligned speeches are included.
 * 
 * @param array &$filter The filter array to modify
 */
function applyDefaultFilters(&$filter) {
    // Filter out specific agenda item types
    $excludedTitles = [
        "Befragung", "Fragestunde", "Wahl der", "Wahl des", 
        "Sitzungseröffnung", "Sitzungsende"
    ];
    
    foreach ($excludedTitles as $title) {
        $filter["must_not"][] = [
            "wildcard" => [
                "relationships.agendaItem.data.attributes.title.keyword" => "*" . $title . "*"
            ]
        ];
    }
    
    // Hide non-public media
    $filter["must_not"][] = [
        "match" => [
            "attributes.public" => false
        ]
    ];
}

/**
 * Process request parameters and build filters
 * 
 * This function processes various request parameters and adds them to the filter array.
 * It handles parameters like electoralPeriod, sessionID, party, and various IDs.
 * 
 * @param array $request The request parameters
 * @param array &$filter The filter array to modify
 * @return int The count of "should" conditions
 */
function processRequestParameters($request, &$filter, $getAllResults = false) {
    $shouldCount = 0;
    
    foreach ($request as $requestKey => $requestValue) {
        // Skip empty values, but allow zero values
        if ($requestValue === "" || $requestValue === null) {
            continue;
        }
        
        switch ($requestKey) {
            case "parliament":
                // TODO: Implement parliament filtering
                break;
                
            case "electoralPeriod":
                if (strlen($requestValue) > 2) {
                    $filter["must"][] = [
                        "term" => [
                            "relationships.electoralPeriod.data.attributes.number" => $requestValue
                        ]
                    ];
                }
                break;
                
            case "electoralPeriodID":
                if (strlen($requestValue) > 2) {
                    $filter["must"][] = [
                        "term" => [
                            "relationships.electoralPeriod.data.id" => $requestValue
                        ]
                    ];
                }
                break;
                
            case "sessionID":
                if (strlen($requestValue) > 2) {
                    $filter["must"][] = [
                        "match" => [
                            "relationships.session.data.id" => $requestValue
                        ]
                    ];
                }
                break;
                
            case "sessionNumber":
                if (strlen($requestValue) >= 1) {
                    $filter["must"][] = [
                        "match" => [
                            "relationships.session.data.attributes.number" => $requestValue
                        ]
                    ];
                }
                break;
                
            case "agendaItemID":
                if (strlen($requestValue) >= 1) {
                    $agendaItemStringsplit = explode("-", $requestValue);
                    $agendaItemID = array_pop($agendaItemStringsplit);
                    $filter["must"][] = [
                        "match" => [
                            "relationships.agendaItem.data.id" => $agendaItemID
                        ]
                    ];
                }
                break;
            
            case "agendaItemTitle":
                if (strlen($requestValue) > 0) {
                    // Create a should query to match either title or officialTitle
                    $filter["must"][] = [
                        "bool" => [
                            "should" => [
                                [
                                    "wildcard" => [
                                        "relationships.agendaItem.data.attributes.title" => [
                                            "value" => "*" . strtolower($requestValue) . "*",
                                            "case_insensitive" => true
                                        ]
                                    ]
                                ],
                                [
                                    "wildcard" => [
                                        "relationships.agendaItem.data.attributes.officialTitle" => [
                                            "value" => "*" . strtolower($requestValue) . "*",
                                            "case_insensitive" => true
                                        ]
                                    ]
                                ]
                            ],
                            "minimum_should_match" => 1
                        ]
                    ];
                }
                break;

            case "mediaID":
                // Partial, case-insensitive match on the media ID; wildcard
                // metacharacters in the input are matched literally.
                $mediaIDPart = is_string($requestValue) ? addcslashes(trim($requestValue), '\\*?') : '';
                if (strlen($mediaIDPart) > 0) {
                    $filter["must"][] = [
                        "wildcard" => [
                            "id.keyword" => [
                                "value" => "*" . $mediaIDPart . "*",
                                "case_insensitive" => true
                            ]
                        ]
                    ];
                }
                break;

            case "party":
            case "faction":
                processPartyOrFactionFilter($requestKey, $requestValue, $filter, $shouldCount);
                break;
                
            case "abgeordnetenwatchID":
            case "fragDenStaatID":
                processExternalIDFilter($requestKey, $requestValue, $request, $filter);
                break;
                
            case "person":
                if (strlen($requestValue) > 1) {
                    $filter["must"][] = createNestedQuery(
                        "annotations.data",
                        [
                            [
                                "match_phrase" => [
                                    "relationships.people.data.label" => $requestValue
                                ]
                            ],
                            [
                                "match" => [
                                    "relationships.people.data.attributes.context" => 'main-speaker'
                                ]
                            ]
                        ]
                    );
                }
                break;
                
            case "personID":
            case "organisationID":
            case "documentID":
            case "termID":
            case "partyID":
            case "factionID":
                processEntityIDFilter($requestKey, $requestValue, $request, $filter, $shouldCount);
                break;
                
            case "procedureID":
                processProcedureIDFilter($requestValue, $filter, $shouldCount);
                break;
                
            case "id":
                if (strlen($requestValue) > 3 && !$getAllResults) {
                    // One speech, or several with their ids separated by commas
                    $mediaIDs = array_values(array_filter(array_map('trim', explode(',', $requestValue)), 'strlen'));
                    if (count($mediaIDs) > 1) {
                        $filter["must"][] = [
                            "bool" => [
                                "should" => array_map(fn ($mediaID) => ["match_phrase" => ["id" => $mediaID]], $mediaIDs),
                                "minimum_should_match" => 1
                            ]
                        ];
                    } else {
                        $filter["must"][] = [
                            "match_phrase" => [
                                "id" => $requestValue
                            ]
                        ];
                    }
                }
                break;
                
            case "dateFrom":
                $filter["must"][] = [
                    "range" => [
                        "attributes.dateStart" => [
                            "gte" => $requestValue
                        ]
                    ]
                ];
                break;
                
            case "dateTo":
                $filter["must"][] = [
                    "range" => [
                        "attributes.dateStart" => [
                            "lte" => $requestValue
                        ]
                    ]
                ];
                break;
                
            case "public":
                $filter["must"][] = [
                    "term" => [
                        "attributes.public" => $requestValue
                    ]
                ];
                break;
                
            case "aligned":
                $filter["must"][] = [
                    "term" => [
                        "attributes.aligned" => $requestValue
                    ]
                ];
                break;
                
            case "numberOfTexts":
                if (is_numeric($requestValue)) {
                    // Use a simple term query for all values including zero
                    $filter["must"][] = [
                        "term" => [
                            "attributes.textContentsCount" => intval($requestValue)
                        ]
                    ];
                }
                break;
        }
    }
    
    return $shouldCount;
}

/**
 * Process party or faction filter
 * 
 * This function adds a filter for party or faction based on the request parameters.
 * 
 * @param string $requestKey The request key (party or faction)
 * @param mixed $requestValue The request value
 * @param array &$filter The filter array to modify
 * @param int &$shouldCount The count of "should" conditions
 */
function processPartyOrFactionFilter($requestKey, $requestValue, &$filter, &$shouldCount) {
    if (is_array($requestValue)) {
        foreach ($requestValue as $partyOrFaction) {
            $filter["should"][] = [
                "match_phrase" => [
                    "relationships.people.data.attributes." . $requestKey . ".label" => $partyOrFaction
                ]
            ];
            $shouldCount++;
        }
    } else {
        $filter["must"][] = [
            "match" => [
                "relationships.people.data.attributes." . $requestKey . ".label" => $requestValue
            ]
        ];
    }
}

/**
 * Process external ID filter (abgeordnetenwatchID or fragDenStaatID)
 * 
 * This function adds a filter for external ID based on the request parameters.
 * 
 * @param string $requestKey The request key
 * @param mixed $requestValue The request value
 * @param array $request The full request array
 * @param array &$filter The filter array to modify
 */
function processExternalIDFilter($requestKey, $requestValue, $request, &$filter) {
    if ($requestKey == "abgeordnetenwatchID" && !isset($request["context"])) {
        $request["context"] = "main-speaker";
    }
    
    $context = isset($request["context"]) && strlen($request["context"]) > 2 
        ? $request["context"] 
        : 'main-speaker';
    
    $filter["must"][] = createNestedQuery(
        "annotations.data",
        [
            [
                "match" => [
                    "annotations.data.attributes.additionalInformation." . $requestKey => $requestValue
                ]
            ],
            [
                "match_phrase" => [
                    "annotations.data.attributes.context" => $context
                ]
            ]
        ]
    );
}

/**
 * Process entity ID filter (personID, organisationID, etc.)
 * 
 * This function adds a filter for entity ID based on the request parameters.
 * 
 * @param string $requestKey The request key
 * @param mixed $requestValue The request value
 * @param array $request The full request array
 * @param array &$filter The filter array to modify
 * @param int &$shouldCount The count of "should" conditions
 */
function processEntityIDFilter($requestKey, $requestValue, $request, &$filter, &$shouldCount) {
    // Determine resource type and default context
    $resourceType = determineResourceType($requestKey);
    $defaultContext = determineDefaultContext($requestKey);
    $globalContext = isset($request["context"]) ? $request["context"] : null;

    // Per-entity role: each token may carry its own context as "<id>~<role>".
    // The "*" wildcard (legacy "all"/"any") means "no context filter" — return an
    // empty context so createEntityIDNestedQuery() adds no context constraint and
    // the per-type default (e.g. main-speaker) is NOT silently applied. An explicit
    // role is used verbatim; only a truly absent role falls back to global/default.
    $resolveContext = function ($role) use ($globalContext, $defaultContext) {
        if ($role !== null && strlen($role) > 0) {
            return ($role === "*" || $role === "all" || $role === "any") ? "" : $role;
        }
        if ($globalContext !== null && strlen($globalContext) > 0) { return $globalContext; }
        return $defaultContext;
    };

    if (is_array($requestValue)) {
        foreach ($requestValue as $entityID) {
            list($id, $role) = parseEntityRoleToken($entityID);
            $filter["should"][] = createEntityIDNestedQuery($id, $resourceType, $resolveContext($role));
        }
        $shouldCount++;
    } else {
        list($id, $role) = parseEntityRoleToken($requestValue);
        $filter["must"][] = createEntityIDNestedQuery($id, $resourceType, $resolveContext($role));
    }
}

/**
 * Split an entity filter token "<id>~<role>" into [id, role].
 *
 * The optional "~role" suffix encodes the per-entity context (e.g. "speaker",
 * "NER", "main-speaker-faction"). Returns role === null when no suffix is
 * present, so callers fall back to the request-wide / per-type default context.
 * The "~" delimiter is safe: Wikidata Q-IDs and term/document IDs never contain it.
 *
 * @param string $token
 * @return array [string $id, string|null $role]
 */
function parseEntityRoleToken($token) {
    $token = (string)$token;
    $pos = strpos($token, "~");
    if ($pos === false) {
        return [$token, null];
    }
    return [substr($token, 0, $pos), substr($token, $pos + 1)];
}

/**
 * Valid per-entity context roles by entity type, default (used when no role is
 * given) listed first. Single source of truth shared by the search backend, the
 * alert matcher and — mirrored in JS (criteria-chips.js) — the filterbar UI.
 *
 * @return array<string, string[]>
 */
function entityContextRoles() {
    return [
        "person"       => ["main-speaker", "speaker", "president", "vice-president", "interim-president", "NER"],
        "organisation" => ["main-speaker-faction", "main-speaker-party", "NER", "proceedingsReference"],
        "term"         => ["NER", "proceedingsReference"],
        "document"     => ["proceedingsReference", "NER"],
    ];
}

/**
 * Determine resource type from request key
 * 
 * This function determines the resource type based on the request key.
 * 
 * @param string $requestKey The request key
 * @return string The resource type
 */
function determineResourceType($requestKey) {
    if ($requestKey == "personID") {
        return "person";
    } else if ($requestKey == "partyID" || $requestKey == "factionID") {
        return "organisation";
    } else {
        return str_replace("ID", "", $requestKey);
    }
}

/**
 * Determine default context from request key
 * 
 * This function determines the default context based on the request key.
 * 
 * @param string $requestKey The request key
 * @return string The default context
 */
function determineDefaultContext($requestKey) {
    if ($requestKey == "personID") {
        return "main-speaker";
    } else if ($requestKey == "partyID") {
        return "main-speaker-party";
    } else if ($requestKey == "factionID") {
        return "main-speaker-faction";
    } else {
        return "";
    }
}

/**
 * Create a nested query for entity ID
 * 
 * This function creates a nested query for entity ID based on the resource type and context.
 * 
 * @param string $entityID The entity ID
 * @param string $resourceType The resource type
 * @param string $context The context
 * @return array The nested query
 */
function createEntityIDNestedQuery($entityID, $resourceType, $context) {
    $query = [
        "nested" => [
            "path" => "annotations.data",
            "query" => [
                "bool" => [
                    "must" => [
                        [
                            "match" => [
                                "annotations.data.id" => $entityID
                            ]
                        ],
                        [
                            "match" => [
                                "annotations.data.type" => $resourceType
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ];
    
    if (isset($context) && strlen($context) > 2) {
        $query["nested"]["query"]["bool"]["must"][] = [
            "match_phrase" => [
                "annotations.data.attributes.context" => $context
            ]
        ];
    }
    
    return $query;
}

/**
 * Process procedure ID filter
 *
 * This function adds a filter for procedure ID based on the request parameters.
 *
 * @param mixed $requestValue The request value (string or array of strings)
 * @param array &$filter The filter array to modify
 * @param int &$shouldCount The count of "should" conditions
 */
function processProcedureIDFilter($requestValue, &$filter, &$shouldCount) {
    if (is_array($requestValue)) {
        $procedureIDs = array_filter($requestValue, function($procedureID) {
            return is_string($procedureID) && strlen($procedureID) > 0;
        });
        if (empty($procedureIDs)) {
            return;
        }
        foreach ($procedureIDs as $procedureID) {
            $filter["should"][] = createProcedureIDQuery($procedureID);
        }
        $shouldCount++;
    } else {
        if (strlen($requestValue) < 1) {
            return;
        }
        $filter["must"][] = createProcedureIDQuery($requestValue);
    }
}

/**
 * Create a query for procedure ID
 *
 * Matches the procedure references of the official documents linked to a
 * speech. These live in relationships.documents.data (a plain object array,
 * not nested), populated from the document table at index time.
 *
 * @param string $procedureID The procedure ID
 * @return array The query
 */
function createProcedureIDQuery($procedureID) {
    return [
        "term" => [
            "relationships.documents.data.attributes.additionalInformation.procedureIDs.id.keyword" => (string)$procedureID
        ]
    ];
}

/**
 * Create a nested query
 * 
 * This function creates a nested query based on the path and must conditions.
 * 
 * @param string $path The path
 * @param array $mustConditions The must conditions
 * @return array The nested query
 */
function createNestedQuery($path, $mustConditions) {
    return [
        "nested" => [
            "path" => $path,
            "query" => [
                "bool" => [
                    "must" => $mustConditions
                ]
            ]
        ]
    ];
}

/**
 * Build the query structure
 * 
 * This function builds the query structure based on the filter, request, and should count.
 * 
 * @param array $filter The filter array
 * @param array $request The request array
 * @param int $shouldCount The count of "should" conditions
 * @return array The query structure
 */
function buildQueryStructure($filter, $request, $shouldCount) {
    $query = [
        "bool" => [
            "filter" => [
                "bool" => [
                    "must" => $filter["must"],
                    "should" => $filter["should"],
                    "must_not" => $filter["must_not"]
                ]
            ]
        ]
    ];
    
    // Process text query if present
    if (isset($request["q"]) && strlen($request["q"]) >= 1) {
        processTextQuery($request, $query);
    }
    
    // Set minimum should match if needed
    if ($shouldCount >= 1) {
        $query["bool"]["filter"]["bool"]["minimum_should_match"] = $shouldCount;
    }
    
    return $query;
}

/**
 * Process text query
 * 
 * This function processes the text query and adds it to the query structure.
 * 
 * @param array $request The request array
 * @param array &$query The query array to modify
 * @param bool $forHighlight Build the highlight variant (see searchBuildHighlightQuery())
 * @return bool Whether a word was answered from the textHTML.prefix / .suffix subfields
 */
function processTextQuery($request, &$query, $forHighlight = false) {
    // Normalize quotation marks
    $request["q"] = str_replace(['„','"','\'','«','«'], '"', $request["q"]);
    
    // Extract exact matches (text in quotes)
    $quotationMarksRegex = '/(["\'])(?:(?=(\\\\?))\2.)*?\1/m';
    preg_match_all($quotationMarksRegex, $request["q"], $exact_query_matches);
    
    // Get fuzzy match (text without quotes)
    $fuzzy_match = preg_replace($quotationMarksRegex, '', $request["q"]);
    
    $boolCondition = isset($request["id"]) ? "should" : "must";
    $query["bool"][$boolCondition] = [];
    
    // Process fuzzy match
    $usedAffix = false;
    if (strlen($fuzzy_match) > 0) {
        $usedAffix = processFuzzyMatch($fuzzy_match, $query, $boolCondition, $forHighlight);
    }
    
    // Process exact matches
    if (!empty($exact_query_matches[0])) {
        processExactMatches($exact_query_matches[0], $query);
    }

    return $usedAffix;
}

/**
 * Classify a search word as a word beginning or a word ending.
 *
 * "Klima*" (one trailing *) and "*gesetz" (one leading *) are answered from the
 * textHTML.prefix / textHTML.suffix subfields, provided the stem is within the
 * lengths those subfields store. Every other shape ("*schutz*", "Klima*gesetz",
 * "a*", "?") is not, and stays a wildcard query on the main field.
 *
 * @param string $queryItem One search word
 * @return array|null ['field' => 'prefix'|'suffix', 'value' => stem], or null
 */
function searchParseWildcardAffix($queryItem) {
    $stem = '([^*?\\\\]{' . SEARCH_INDEX_AFFIX_MIN_CHARS . ',' . SEARCH_INDEX_AFFIX_MAX_CHARS . '})';
    if (preg_match('/^' . $stem . '\*\z/u', $queryItem, $matches)) {
        return ["field" => "prefix", "value" => $matches[1]];
    }
    if (preg_match('/^\*' . $stem . '\z/u', $queryItem, $matches)) {
        return ["field" => "suffix", "value" => $matches[1]];
    }
    return null;
}

/**
 * Highlight query for the transcript field, when the text query needs one.
 *
 * A word answered from textHTML.prefix / textHTML.suffix matches on a different
 * field than the highlighted one, so the highlighter would mark nothing. This
 * rebuilds the text query with those words as the equivalent wildcard on
 * textHTML; every other clause is the same as in the search query.
 *
 * @param array $request The request parameters
 * @return array|null The highlight query, or null when the search query is highlighted as is
 */
function searchBuildHighlightQuery($request) {
    if (!isset($request["q"]) || strlen($request["q"]) < 1) {
        return null;
    }
    $highlightQuery = [];
    return processTextQuery($request, $highlightQuery, true) ? $highlightQuery : null;
}

/**
 * Process fuzzy match
 * 
 * This function processes fuzzy matches and adds them to the query structure.
 * 
 * @param string $fuzzy_match The fuzzy match text
 * @param array &$query The query array to modify
 * @param string $boolCondition The bool condition
 * @param bool $forHighlight Emit word beginnings / endings as wildcards on textHTML
 * @return bool Whether a word was answered from the textHTML.prefix / .suffix subfields
 */
function processFuzzyMatch($fuzzy_match, &$query, $boolCondition, $forHighlight = false) {
    $query_array = preg_split("/(\s)/", $fuzzy_match);
    $usedAffix = false;
    
    foreach ($query_array as $query_item) {
        if (empty($query_item)) {
            continue;
        }
        
        $affix = searchParseWildcardAffix($query_item);
        if ($affix !== null) {
            $usedAffix = true;
        }

        if ($affix !== null && !$forHighlight) {
            // Word beginning / ending: a single term in the subfield, scored by
            // how often words with that beginning / ending occur in the speech.
            $query["bool"][$boolCondition][] = [
                "match" => [
                    "attributes.textContents.textHTML." . $affix["field"] => [
                        "query" => $affix["value"]
                    ]
                ]
            ];
        } else if ($affix !== null) {
            // Highlight variant: the same words as a wildcard on the highlighted
            // field. No scoring rewrite, so it is never expanded into clauses.
            $query["bool"][$boolCondition][] = [
                "wildcard" => [
                    "attributes.textContents.textHTML" => [
                        "value" => $query_item,
                        "case_insensitive" => true
                    ]
                ]
            ];
        } else if (strpos($query_item, '*') !== false) {
            // Any other wildcard shape: expanded into one clause per matching
            // word, so it is bounded by indices.query.bool.max_clause_count.
            $query["bool"][$boolCondition][] = [
                "wildcard" => [
                    "attributes.textContents.textHTML" => [
                        "value" => $query_item,
                        "case_insensitive" => true,
                        "boost" => 1.0,
                        "rewrite" => "scoring_boolean"
                    ]
                ]
            ];
        } else {
            // Regular match
            $query["bool"][$boolCondition][] = [
                "match" => [
                    "attributes.textContents.textHTML" => [
                        "query" => $query_item,
                        "operator" => "or"
                    ]
                ]
            ];
        }
    }

    return $usedAffix;
}

/**
 * Process exact matches
 * 
 * This function processes exact matches and adds them to the query structure.
 * 
 * @param array $exact_query_matches The exact query matches
 * @param array &$query The query array to modify
 */
function processExactMatches($exact_query_matches, &$query) {
    foreach ($exact_query_matches as $exact_match) {
        $exact_match = preg_replace('/(["\'])/m', '', $exact_match);
        $exact_query_array = preg_split("/(\s)/", $exact_match);
        
        if (count($exact_query_array) > 1) {
            // Phrase match for multiple words
            $query["bool"]["must"][] = [
                "match_phrase" => [
                    "attributes.textContents.textHTML" => $exact_match
                ]
            ];
        } else {
            // Single word exact match
            $query["bool"]["must"][] = [
                "match" => [
                    "attributes.textContents.textHTML" => [
                        "query" => $exact_match,
                        "operator" => "and"
                    ]
                ]
            ];
        }
    }
}

/**
 * Determine sorting based on request
 * 
 * This function determines the sorting based on the request parameters.
 * 
 * @param array $request The request array
 * @return array The sort array
 */
function determineSorting($request) {
    if (isset($request["sort"])) {
        if ($request["sort"] == 'date-asc' || $request["sort"] == 'topic-asc') {
            return ["attributes.dateStartTimestamp" => "asc"];
        } else if ($request["sort"] == 'date-desc' || $request["sort"] == 'topic-desc') {
            return ["attributes.dateStartTimestamp" => "desc"];
        } else if ($request["sort"] == 'duration-asc') {
            return ["attributes.duration" => "asc"];
        } else if ($request["sort"] == 'duration-desc') {
            return ["attributes.duration" => "desc"];
        } else if ($request["sort"] == 'changed-asc') {
            return ["attributes.lastChangedTimestamp" => "asc"];
        } else if ($request["sort"] == 'changed-desc') {
            return ["attributes.lastChangedTimestamp" => "desc"];
        }
    }
    
    return ["_score"];
}

/**
 * Largest from+size OpenSearch will serve (the index max_result_window default).
 * Requests beyond it fail, so it caps both the getAllResults page size and the
 * last page mediaSearch() is willing to advertise in its pagination links.
 */
const OPTV_SEARCH_MAX_RESULT_WINDOW = 10000;

/**
 * _source projection behind `fields=queue`.
 *
 * The queue panel needs a speaker, a faction, a title, a duration and a date per
 * item — not the transcript. Pulling the full document for 50 speeches ships
 * megabytes of textContents nobody looks at, so the compact node is projected
 * from these fields instead.
 *
 * annotations.data is in the list on purpose: it is what mediaMainSpeaker() /
 * mediaMainFaction() / mediaMainSpeakerRole() read to decide who the speaker is,
 * and reusing them beats inventing a second convention. It never leaves the
 * server — mediaSearch() folds it into scalar attributes before responding.
 *
 * Of the transcript only the speaker status of its segments is in the list:
 * mediaMainSpeakerChair() reads from it whether the chair holds the item.
 */
const OPTV_QUEUE_SOURCE_FIELDS = [
    "id",
    "attributes.dateStart",
    "attributes.duration",
    "attributes.parliament",
    "attributes.textContents.textBody.speakerstatus",
    "relationships.agendaItem.data.attributes.title",
    "relationships.people.data",
    "relationships.organisations.data",
    "annotations.data",
];

/**
 * Field that exists in the index but is not part of the media document.
 *
 * `cleanText` is the speech with interjections and chair segments removed,
 * derived at write time (modules/search-index/indexer.php) so that
 * significant_text has something to rank distinctive vocabulary over. It has to
 * live in _source for significant_text to re-analyse it, so any read path that
 * would otherwise hand the whole document back has to exclude it explicitly —
 * it is index machinery, not part of the media API.
 */
const OPTV_INDEX_ONLY_FIELD = "cleanText";

/**
 * Whether a request asked for the compact queue projection (`fields=queue`).
 *
 * @param array $request The request parameters
 * @return bool
 */
function searchQueueFieldsRequested($request) {
    return isset($request["fields"]) && $request["fields"] === "queue";
}

/**
 * Ceiling on a `fields=queue` result set.
 *
 * A queue node is small, but it is not free: it carries the people, organisation
 * and annotation arrays out of the index so the main-speaker helpers can run.
 * Ten thousand of those exhaust PHP's memory limit, so the queue projection caps
 * out well below OPTV_SEARCH_MAX_RESULT_WINDOW. The panel pages through it 50 at
 * a time and never needs more; a resolved live playlist is capped here too.
 */
const OPTV_QUEUE_MAX_RESULTS = 500;

/**
 * Calculate pagination parameters
 *
 * This function calculates pagination based on the request parameters.
 *
 * @param array $request The request array
 * @param bool $getAllResults Whether to get all results
 * @param array $config The configuration array
 * @return array The pagination parameters
 */
function calculatePagination($request, $getAllResults, $config) {
    // Check if a limit parameter is set and use it to override the default
    $pageSize = $config["display"]["speechesPerPage"];
    if (isset($request["limit"]) && is_numeric($request["limit"]) && intval($request["limit"]) > 0) {
        $pageSize = intval($request["limit"]);
    }

    $maxFullResults = ($getAllResults === true) ? OPTV_SEARCH_MAX_RESULT_WINDOW : $pageSize;

    // The queue projection is far heavier per document than a bare id, so an
    // all-results queue query is capped rather than allowed to run to 10.000.
    if ($getAllResults === true && searchQueueFieldsRequested($request)) {
        $maxFullResults = OPTV_QUEUE_MAX_RESULTS;
    }

    $from = 0;
    
    // Bypass pagination when searching for a specific ID to ensure we find the item
    if (isset($request["id"]) && strlen($request["id"]) > 3) {
        $from = 0;
    } else if (isset($request["page"]) && !$getAllResults) {
        $from = (intval($request["page"]) - 1) * $pageSize;
    }
    
    return [
        "from" => $from,
        "size" => $maxFullResults
    ];
}

/**
 * Build the final query body
 * 
 * This function builds the final query body based on the query, sort, and pagination.
 * 
 * @param array $query The query structure
 * @param array $sort The sort array
 * @param array $pagination The pagination parameters
 * @param bool $getAllResults Whether to get all results
 * @param bool $queueFields Whether to project the compact queue node (fields=queue)
 * @return array The final query body
 */
function buildFinalQueryBody($query, $sort, $pagination, $getAllResults, $queueFields = false) {
    $data = [
        "from" => $pagination["from"],
        "size" => $pagination["size"],
        "sort" => $sort,
        "query" => $query
    ];

    if ($getAllResults === false) {
        $data["highlight"] = [
            "number_of_fragments" => 0,
            "fields" => [
                "attributes.textContents.textHTML" => new \stdClass()
            ]
        ];
    } else {
        $data["_source"] = ["id"];
    }

    // fields=queue overrides both branches: it needs more than the bare id that
    // getAllResults leaves, and far less than the full document the paged path
    // returns. Highlighting is untouched either way — searchSpeeches() re-adds it
    // unconditionally below, which is why segments come back even with
    // getAllResults=1.
    if ($queueFields) {
        $data["_source"] = OPTV_QUEUE_SOURCE_FIELDS;
    }

    return $data;
}

/**
 * Add aggregations to the query body
 * 
 * This function adds aggregations to the query body for counting types and dates.
 * 
 * @param array &$data The query body to modify
 */
function addAggregations(&$data) {
    // Nested aggregation for types count
    $data["aggs"]["types_count"]["nested"]["path"] = "annotations.data";
    
    // Factions aggregation
    $data["aggs"]["types_count"]["aggs"]["factions"]["filter"]["bool"]["filter"]["term"]["annotations.data.attributes.context"] = "main-speaker-faction";
    $data["aggs"]["types_count"]["aggs"]["factions"]["aggs"]["terms"]["terms"]["field"] = "annotations.data.id";
    $data["aggs"]["types_count"]["aggs"]["factions"]["aggs"]["terms"]["terms"]["size"] = 20;
    
    // Date range aggregations
    $data["aggs"]["dateFirst"]["min"]["field"] = "attributes.dateStart";
    $data["aggs"]["dateLast"]["max"]["field"] = "attributes.dateEnd";
    
    // Date histogram aggregation
    $data["aggs"]["datesCount"]["date_histogram"]["field"] = "attributes.dateStart";
    $data["aggs"]["datesCount"]["date_histogram"]["calendar_interval"] = "day";
    $data["aggs"]["datesCount"]["date_histogram"]["min_doc_count"] = 1;
    $data["aggs"]["datesCount"]["date_histogram"]["format"] = "yyyy-MM-dd";
}



/**
 * Search for agenda item autocomplete suggestions based on a query
 * 
 * This function provides autocomplete suggestions for agenda item titles.
 * It searches both title and officialTitle fields using match_phrase_prefix queries.
 * 
 * @param string $query The query to search for suggestions
 * @return array An array of autocomplete suggestions
 */
function searchAgendaItemAutocomplete($query) {
    
    if (!isset($query) || strlen($query) <= 2) {
        return array();
    }
    
    require_once(__DIR__.'/../../api/v1/utilities.php');

    $ESClient = getApiOpenSearchClient();
    if (is_array($ESClient) && isset($ESClient["errors"])) {
        return array();
    }

    $data = getAgendaItemAutocompleteSearchBody($query);
    
    $searchParams = array("index" => getSearchIndexPattern(), "body" => $data);
    
    // Debug: Log the query for troubleshooting
    global $DEBUG_MODE;
    if ($DEBUG_MODE) {
        error_log("Agenda Item Autocomplete Query: " . json_encode($data, JSON_PRETTY_PRINT));
    }
    
    try {
        $results = $ESClient->search($searchParams);
        
        // Debug: Log the results for troubleshooting
        global $DEBUG_MODE;
        if ($DEBUG_MODE) {
            error_log("Agenda Item Autocomplete Results: " . json_encode($results, JSON_PRETTY_PRINT));
        }
    } catch(Exception $e) {
        global $DEBUG_MODE;
        if ($DEBUG_MODE) {
            error_log("Agenda Item Autocomplete Error: " . $e->getMessage());
        }
        return array();
    }

    $return = array();
    
    if ($results && isset($results["hits"]["hits"])) {
        $seenTitles = array();
        
        foreach ($results["hits"]["hits"] as $hit) {
            $agendaItem = $hit["_source"]["relationships"]["agendaItem"]["data"];
            $highlight = $hit["highlight"] ?? array();
            
            if (isset($agendaItem["attributes"])) {
                $title = $agendaItem["attributes"]["title"] ?? "";
                $officialTitle = $agendaItem["attributes"]["officialTitle"] ?? "";
                $agendaItemId = $agendaItem["id"] ?? "";
                
                // Use highlighted title if available, otherwise use original
                $highlightedTitle = "";
                if (isset($highlight["relationships.agendaItem.data.attributes.title.autocomplete"][0])) {
                    $highlightedTitle = $highlight["relationships.agendaItem.data.attributes.title.autocomplete"][0];
                } else {
                    $highlightedTitle = $title;
                }
                
                // Use highlighted official title if available, otherwise use original
                $highlightedOfficialTitle = "";
                if (isset($highlight["relationships.agendaItem.data.attributes.officialTitle.autocomplete"][0])) {
                    $highlightedOfficialTitle = $highlight["relationships.agendaItem.data.attributes.officialTitle.autocomplete"][0];
                } else {
                    $highlightedOfficialTitle = $officialTitle;
                }
                
                // Add title if it exists, not already seen, and contains the query
                if (!empty($title) && !in_array($title, $seenTitles) && 
                    (stripos($title, $query) !== false || stripos($highlightedTitle, '<em>') !== false)) {
                    $return[] = array(
                        "text" => $title,
                        "highlightedText" => $highlightedTitle,
                        "id" => $agendaItemId,
                        "type" => "title"
                    );
                    $seenTitles[] = $title;
                }
                
                // Add official title if it exists, is different from title, not already seen, and contains the query
                if (!empty($officialTitle) && $officialTitle !== $title && !in_array($officialTitle, $seenTitles) &&
                    (stripos($officialTitle, $query) !== false || stripos($highlightedOfficialTitle, '<em>') !== false)) {
                    $return[] = array(
                        "text" => $officialTitle,
                        "highlightedText" => $highlightedOfficialTitle,
                        "id" => $agendaItemId,
                        "type" => "officialTitle"
                    );
                    $seenTitles[] = $officialTitle;
                }
            }
            
            // Limit results to 10 suggestions
            if (count($return) >= 10) {
                break;
            }
        }
    }

    return $return;
}

/**
 * Build an agenda item autocomplete search query body
 * 
 * This function creates a search query body specifically for agenda item autocomplete functionality.
 * It uses match_phrase_prefix queries on both title and officialTitle fields with highlighting.
 * 
 * @param string $query The query to search for suggestions
 * @return array The agenda item autocomplete search query body
 */
function getAgendaItemAutocompleteSearchBody($query) {
    
    $maxResults = 20; // Get more results to account for deduplication

    $data = array(
        "size" => $maxResults,
        "query" => array(
            "bool" => array(
                "should" => array(
                    array(
                        "match_phrase_prefix" => array(
                            "relationships.agendaItem.data.attributes.title.autocomplete" => array(
                                "query" => $query,
                                "max_expansions" => 10
                            )
                        )
                    ),
                    array(
                        "match_phrase_prefix" => array(
                            "relationships.agendaItem.data.attributes.officialTitle.autocomplete" => array(
                                "query" => $query,
                                "max_expansions" => 10
                            )
                        )
                    )
                ),
                "minimum_should_match" => 1
            )
        ),
        "highlight" => array(
            "number_of_fragments" => 0,
            "pre_tags" => array("<em>"),
            "post_tags" => array("</em>"),
            "fields" => array(
                "relationships.agendaItem.data.attributes.title.autocomplete" => new \stdClass(),
                "relationships.agendaItem.data.attributes.officialTitle.autocomplete" => new \stdClass()
            )
        ),
        "_source" => array(
            "relationships.agendaItem.data.attributes.title",
            "relationships.agendaItem.data.attributes.officialTitle",
            "relationships.agendaItem.data.id"
        )
    );

    return $data;
}

/**
 * Get the inner HTML content of a DOM node
 * 
 * This function extracts the inner HTML content of a DOM node,
 * which is useful for processing highlighted search results.
 * 
 * @param DOMNode $element The DOM node to extract inner HTML from
 * @return string The inner HTML content of the node
 */
function DOMinnerHTML(DOMNode $element) { 
    $innerHTML = ""; 
    $children  = $element->childNodes;

    foreach ($children as $child) 
    { 
        $innerHTML .= $element->ownerDocument->saveHTML($child);
    }

    return $innerHTML; 
}

/**
 * Highlight the search term in the text by wrapping it with <em> tags
 * 
 * @param string $text The text to highlight
 * @param string $searchTerm The search term to highlight
 * @return string The text with highlighted search term
 */
function highlightSearchTerm($text, $searchTerm) {
    if (empty($searchTerm)) {
        return $text;
    }
    
    // Case-insensitive replacement
    $pattern = '/(' . preg_quote($searchTerm, '/') . ')/i';
    $replacement = '<em>$1</em>';
    
    return preg_replace($pattern, $replacement, $text);
}

?>