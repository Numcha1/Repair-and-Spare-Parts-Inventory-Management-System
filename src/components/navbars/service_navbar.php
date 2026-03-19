<?php
require_once __DIR__ . '/../../helpers/service_notification_helper.php';

$service_notification_items = [];
$service_notification_unread = 0;
$service_notification_limit = 6;
$service_user_id = intval($_SESSION['user_id'] ?? 0);

if (isset($conn) && $conn instanceof mysqli && $service_user_id > 0) {
    $service_summary = serviceNotificationsGetSummary($conn, $service_user_id);
    $service_notification_unread = intval($service_summary['unread_count'] ?? 0);
    $service_notification_items = serviceNotificationsGetUnreadItems($conn, $service_user_id, $service_notification_limit);
}

$service_badge_text = $service_notification_unread > 99 ? '99+' : strval($service_notification_unread);
?>
<div class="navbar service-navbar">
    <a href="service_dashboard.php">แดชบอร์ด</a>
    <a href="service_queue.php">งานที่รอรับ</a>
    <a href="service_repairs.php">งานซ่อมของฉัน</a>
    <a href="service_request_parts.php">ขอเบิกอะไหล่</a>

    <div class="service-notify-wrap">
        <button
            type="button"
            id="serviceNotifyToggle"
            class="notify-toggle<?php echo $service_notification_unread > 0 ? ' has-new' : ''; ?>"
            aria-haspopup="dialog"
            aria-expanded="false"
            aria-controls="serviceNotifyPanel"
        >
            <span class="nav-bell" aria-hidden="true">&#128276;</span>
            <span class="notify-label">แจ้งเตือน</span>
            <?php if ($service_notification_unread > 0): ?>
                <span id="serviceNotifyBadge" class="nav-badge"><?php echo htmlspecialchars($service_badge_text, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endif; ?>
        </button>

        <div id="serviceNotifyPanel" class="service-notify-panel" hidden>
            <div class="notify-header">
                <strong>แจ้งเตือน</strong>
                <button type="button" id="serviceNotifyClose" class="notify-close" aria-label="ปิด">&times;</button>
            </div>

            <div class="notify-actions">
                <button type="button" id="serviceNotifyReadAll" class="notify-action-btn">อ่านทั้งหมด</button>
                <a href="service_queue.php" class="notify-action-link">ดูแจ้งเตือนทั้งหมด</a>
            </div>

            <div id="serviceNotifyList" class="notify-list">
                <?php if (!empty($service_notification_items)): ?>
                    <?php foreach ($service_notification_items as $notify_item): ?>
                        <?php
                        $notify_time = formatAppDateTime($notify_item['notify_at'] ?? '');
                        $is_unread = !empty($notify_item['is_unread']);
                        $notify_repair_id = intval($notify_item['repair_id'] ?? 0);
                        $notify_href = 'service_queue.php';
                        if ($notify_repair_id > 0) {
                            $notify_href .= '?read_notify_id=' . $notify_repair_id;
                        }
                        ?>
                        <a href="<?php echo htmlspecialchars($notify_href, ENT_QUOTES, 'UTF-8'); ?>" class="notify-item<?php echo $is_unread ? ' unread' : ''; ?>">
                            <span class="notify-item-icon" aria-hidden="true">&#128266;</span>
                            <span class="notify-item-body">
                                <span class="notify-item-title">มีงานซ่อมใหม่เข้ามา</span>
                                <span class="notify-item-subtitle"><?php echo htmlspecialchars($notify_item['subtitle'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="notify-item-time"><?php echo htmlspecialchars($notify_time, ENT_QUOTES, 'UTF-8'); ?></span>
                            </span>
                            <?php if ($is_unread): ?>
                                <span class="notify-item-dot" aria-hidden="true"></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="notify-empty">ยังไม่มีแจ้งเตือนใหม่</div>
                <?php endif; ?>
            </div>

            <div class="notify-footer">
                <a href="service_queue.php" class="notify-more">เพิ่มเติม</a>
            </div>
        </div>
    </div>

    <a href="logout.php" class="logout-link">ออกจากระบบ</a>
</div>

<script>
(function () {
    var toggle = document.getElementById('serviceNotifyToggle');
    var panel = document.getElementById('serviceNotifyPanel');
    var closeBtn = document.getElementById('serviceNotifyClose');
    var readAllBtn = document.getElementById('serviceNotifyReadAll');
    var listNode = document.getElementById('serviceNotifyList');
    var apiUrl = 'service_notifications_api.php';
    var stream = null;
    var streamRetryTimer = null;
    var fallbackInterval = null;
    var streamReconnectDelayMs = 5000;
    var streamLimit = 6;

    if (!toggle || !panel || !closeBtn || !readAllBtn || !listNode) {
        return;
    }

    function setPanelOpen(opened) {
        panel.hidden = !opened;
        toggle.setAttribute('aria-expanded', opened ? 'true' : 'false');
    }

    function ensureBadge(count) {
        var oldBadge = document.getElementById('serviceNotifyBadge');
        if (count > 0) {
            var text = count > 99 ? '99+' : String(count);
            if (!oldBadge) {
                oldBadge = document.createElement('span');
                oldBadge.id = 'serviceNotifyBadge';
                oldBadge.className = 'nav-badge';
                toggle.appendChild(oldBadge);
            }
            oldBadge.textContent = text;
            toggle.classList.add('has-new');
        } else {
            if (oldBadge) {
                oldBadge.remove();
            }
            toggle.classList.remove('has-new');
        }
    }

    function createNotifyItem(item) {
        var anchor = document.createElement('a');
        anchor.className = 'notify-item' + (item.is_unread ? ' unread' : '');
        anchor.href = item.url || 'service_queue.php';

        var icon = document.createElement('span');
        icon.className = 'notify-item-icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = '&#128266;';

        var body = document.createElement('span');
        body.className = 'notify-item-body';

        var title = document.createElement('span');
        title.className = 'notify-item-title';
        title.textContent = item.title || 'มีงานซ่อมใหม่เข้ามา';

        var subtitle = document.createElement('span');
        subtitle.className = 'notify-item-subtitle';
        subtitle.textContent = item.subtitle || '-';

        var time = document.createElement('span');
        time.className = 'notify-item-time';
        time.textContent = item.time || '-';

        body.appendChild(title);
        body.appendChild(subtitle);
        body.appendChild(time);

        anchor.appendChild(icon);
        anchor.appendChild(body);

        if (item.is_unread) {
            var dot = document.createElement('span');
            dot.className = 'notify-item-dot';
            dot.setAttribute('aria-hidden', 'true');
            anchor.appendChild(dot);
        }

        return anchor;
    }

    function renderNotificationList(items) {
        listNode.innerHTML = '';

        if (!items || items.length === 0) {
            var emptyNode = document.createElement('div');
            emptyNode.className = 'notify-empty';
            emptyNode.textContent = 'ยังไม่มีแจ้งเตือนใหม่';
            listNode.appendChild(emptyNode);
            return;
        }

        items.forEach(function (item) {
            listNode.appendChild(createNotifyItem(item));
        });
    }

    function applyPayload(data) {
        ensureBadge(parseInt(data.unread_count || 0, 10));
        renderNotificationList(data.items || []);
    }

    function refreshNotifications() {
        return fetch(apiUrl + '?action=list&limit=' + streamLimit + '&_=' + Date.now(), {
            method: 'GET',
            credentials: 'same-origin'
        })
            .then(function (res) {
                if (!res.ok) {
                    throw new Error('โหลดการแจ้งเตือนไม่สำเร็จ');
                }
                return res.json();
            })
            .then(function (data) {
                if (!data || !data.ok) {
                    throw new Error('ข้อมูลแจ้งเตือนไม่ถูกต้อง');
                }

                applyPayload(data);
            })
            .catch(function () {
                // คงข้อมูลเดิมไว้เมื่อเรียกไม่สำเร็จ
            });
    }

    function stopFallbackPolling() {
        if (fallbackInterval) {
            clearInterval(fallbackInterval);
            fallbackInterval = null;
        }
    }

    function startFallbackPolling() {
        stopFallbackPolling();
        refreshNotifications();
        fallbackInterval = setInterval(refreshNotifications, 30000);
    }

    function closeStream() {
        if (stream) {
            stream.close();
            stream = null;
        }
    }

    function startNotificationStream() {
        closeStream();
        stopFallbackPolling();

        if (!window.EventSource) {
            startFallbackPolling();
            return;
        }

        stream = new EventSource(apiUrl + '?action=stream&limit=' + streamLimit);

        stream.addEventListener('notifications', function (event) {
            var payload;
            try {
                payload = JSON.parse(event.data || '{}');
            } catch (error) {
                return;
            }

            if (!payload || !payload.ok) {
                return;
            }

            applyPayload(payload);
        });

        stream.addEventListener('ping', function () {
            // เหตุการณ์ keep-alive
        });

        stream.onerror = function () {
            closeStream();
            if (!streamRetryTimer) {
                streamRetryTimer = setTimeout(function () {
                    streamRetryTimer = null;
                    startNotificationStream();
                }, streamReconnectDelayMs);
            }
        };
    }

    function markAllRead() {
        readAllBtn.disabled = true;

        fetch(apiUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: 'action=mark_all'
        })
            .then(function (res) {
                if (!res.ok) {
                    throw new Error('อัปเดตการอ่านทั้งหมดไม่สำเร็จ');
                }
                return res.json();
            })
            .then(function (data) {
                if (!data || !data.ok) {
                    throw new Error('ข้อมูลตอบกลับไม่ถูกต้อง');
                }
                return refreshNotifications();
            })
            .finally(function () {
                readAllBtn.disabled = false;
            });
    }

    toggle.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();

        var opening = panel.hidden;
        setPanelOpen(opening);
        if (opening) {
            refreshNotifications();
        }
    });

    closeBtn.addEventListener('click', function (event) {
        event.preventDefault();
        setPanelOpen(false);
    });

    readAllBtn.addEventListener('click', function (event) {
        event.preventDefault();
        markAllRead();
    });

    document.addEventListener('click', function (event) {
        if (panel.hidden) {
            return;
        }

        if (!panel.contains(event.target) && !toggle.contains(event.target)) {
            setPanelOpen(false);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !panel.hidden) {
            setPanelOpen(false);
        }
    });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            refreshNotifications();
            if (!stream) {
                startNotificationStream();
            }
        }
    });

    window.addEventListener('beforeunload', function () {
        closeStream();
        stopFallbackPolling();
        if (streamRetryTimer) {
            clearTimeout(streamRetryTimer);
            streamRetryTimer = null;
        }
    });

    refreshNotifications();
    startNotificationStream();
})();
</script>