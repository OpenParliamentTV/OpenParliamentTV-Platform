<?php
/**
 * The inbox of a user, as the notifications page and the bell show it.
 *
 * A notification about a speech belongs to the alert that matched it, so the inbox is organised by alert: every alert with unread notifications is a group, holding the speeches it found. Messages (broadcasts and system events) belong to no alert and stand on their own.
 *
 * All functions take the platform connection and the id of the user whose inbox it is; none of them reads the session.
 */

require_once(__DIR__ . "/notifications.php");

/**
 * The alerts that have unread notifications, the one that matched last first.
 *
 * @return array[] One entry per alert: alertID, criteria (as stored, with its `_labels`; empty when the alert is gone), unread, read, latest
 */
function notificationGetAlertGroups($userId, $db) {
    global $config;

    $rows = $db->getAll(
        "SELECT n.NotificationAlertID AS alertID, a.AlertCriteria AS criteria,
                SUM(n.NotificationRead = 0) AS unread, SUM(n.NotificationRead = 1) AS readCount,
                MAX(CASE WHEN n.NotificationRead = 0 THEN n.NotificationCreated END) AS latest
         FROM ?n n LEFT JOIN ?n a ON n.NotificationAlertID = a.AlertID
         WHERE n.NotificationUserID = ?i AND n.NotificationType = 'alert' AND n.NotificationAlertID IS NOT NULL
         GROUP BY n.NotificationAlertID, a.AlertCriteria
         HAVING unread > 0
         ORDER BY latest DESC, n.NotificationAlertID DESC",
        $config["platform"]["sql"]["tbl"]["Notification"], $config["platform"]["sql"]["tbl"]["Alert"], $userId
    );

    return array_map(function ($row) {
        $criteria = !empty($row["criteria"]) ? json_decode($row["criteria"], true) : null;
        return [
            "alertID" => (int)$row["alertID"],
            "criteria" => is_array($criteria) ? $criteria : [],
            "unread" => (int)$row["unread"],
            "read" => (int)$row["readCount"],
            "latest" => $row["latest"],
        ];
    }, $rows ?: []);
}

/**
 * The speeches one alert found, the one it found last first.
 *
 * @param bool $read Those the user has seen (true) or the new ones (false)
 * @return string[] Media ids
 */
function notificationGetGroupMediaIDs($userId, $alertID, $read, $limit, $offset, $db) {
    global $config;

    return $db->getCol(
        "SELECT NotificationMediaID FROM ?n
         WHERE NotificationUserID = ?i AND NotificationType = 'alert' AND NotificationAlertID = ?i
           AND NotificationRead = ?i AND NotificationMediaID IS NOT NULL
         ORDER BY NotificationID DESC LIMIT ?i OFFSET ?i",
        $config["platform"]["sql"]["tbl"]["Notification"], $userId, $alertID, $read ? 1 : 0, max(1, (int)$limit), max(0, (int)$offset)
    ) ?: [];
}

/**
 * The unread messages, the newest first.
 *
 * @return array[] Notification rows
 */
function notificationGetMessages($userId, $limit, $db) {
    global $config;

    return $db->getAll(
        "SELECT * FROM ?n
         WHERE NotificationUserID = ?i AND NotificationType <> 'alert' AND NotificationRead = 0
         ORDER BY NotificationCreated DESC, NotificationID DESC LIMIT ?i",
        $config["platform"]["sql"]["tbl"]["Notification"], $userId, max(1, (int)$limit)
    ) ?: [];
}

/**
 * The query string that carries the criteria of an alert, without the leading "?": what a link to a speech needs for the player to show the passages the alert matched.
 */
function notificationCriteriaQueryString($criteria) {
    return (string)parse_url(alertCriteriaSearchUrl($criteria), PHP_URL_QUERY);
}
