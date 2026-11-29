<?php
// conversation.php — Real chat thread with MySQL (enhanced)

require 'config.php';
require 'auth_check.php';

$current_user_id = (int)$_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? '';

// ── 1. Validate ?with= parameter ─────────────────────────
if (!isset($_GET['with']) || !ctype_digit($_GET['with'])) {
    header('Location: messages.php');
    exit();
}

$other_user_id = (int)$_GET['with'];

if ($other_user_id === $current_user_id) {
    header('Location: messages.php');
    exit();
}

// ── 2. Fetch other user's info ───────────────────────────
$stmt = $conn->prepare("SELECT id, name, profile_photo FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $other_user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    header('Location: messages.php');
    exit();
}

$other_user = $result->fetch_assoc();
$stmt->close();

// ── 3. Fetch all messages between these two users ────────
$msg_stmt = $conn->prepare("
    SELECT sender_id, receiver_id, message AS text, is_read, created_at AS time
    FROM messages
    WHERE (sender_id = ? AND receiver_id = ?)
       OR (sender_id = ? AND receiver_id = ?)
    ORDER BY created_at ASC
");
$msg_stmt->bind_param('iiii', $current_user_id, $other_user_id, $other_user_id, $current_user_id);
$msg_stmt->execute();
$msg_result = $msg_stmt->get_result();

$messages = [];
while ($row = $msg_result->fetch_assoc()) {
    $messages[] = $row;
}
$msg_stmt->close();

// ── 4. Mark unread messages as read ──────────────────────
$read_stmt = $conn->prepare("
    UPDATE messages 
    SET is_read = 1 
    WHERE sender_id = ? AND receiver_id = ? AND is_read = 0
");
$read_stmt->bind_param('ii', $other_user_id, $current_user_id);
$read_stmt->execute();
$read_stmt->close();

// ── Helper functions ─────────────────────────────────────
function formatChatTime($datetime) {
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;

    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . 'm';
    if ($diff < 86400) return date('g:i A', $time);
    if ($diff < 172800) return 'Yesterday ' . date('g:i A', $time);
    return date('M j, g:i A', $time);
}

function formatDateDivider($datetime) {
    $time = strtotime($datetime);
    $today = strtotime('today');
    $yesterday = strtotime('yesterday');

    if ($time >= $today) return 'Today';
    if ($time >= $yesterday) return 'Yesterday';
    return date('F j, Y', $time);
}

// ── Helper: get pending booking count for navbar ─────────
$pending_count = 0;
if (function_exists('getPendingBookingCount')) {
    $pending_count = getPendingBookingCount($conn, $current_user_id, $user_role);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?= htmlspecialchars($other_user['name'], ENT_QUOTES, 'UTF-8') ?> — Sewa Garau</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg:           #f5f7fa;
            --surface:      #ffffff;
            --wa-teal:      #075e54;
            --wa-teal-dark: #054c44;
            --wa-green:     #25d366;
            --wa-light:     #dcf8c6;
            --wa-blue:      #34b7f1;
            --primary:      #075e54;
            --primary-soft: #e8f8ef;
            --accent:       #f6b41a;
            --green:        #25d366;
            --green-soft:   #e8f8ef;
            --green-dark:   #128c7e;
            --text:         #1a1a2e;
            --text-muted:   #8892a0;
            --border:       #e8ecf1;
            --border-light: #f0f2f5;
            --shadow:       0 2px 12px rgba(0,0,0,0.06);
            --shadow-lg:    0 8px 32px rgba(0,0,0,0.08);
            --transition:   0.25s ease;

            /* Chat colors */
            --msg-me-bg:    #dcf8c6;
            --msg-me-text:  #1a1a1a;
            --msg-them-bg:  #ffffff;
            --msg-them-text: #1a1a1a;
            --chat-bg:      #efeae2;
        }

        html, body {
            height: 100%;
            overflow: hidden;
        }

        body {
            font-family: 'Inter', 'DM Sans', sans-serif;
            background: var(--chat-bg);
            color: var(--text);
            line-height: 1.6;
            display: flex;
            flex-direction: column;
        }

        /* ═══ CHAT HEADER ════════════════════════════════════ */
        .chat-header {
            background: var(--surface);
            border-bottom: 1px solid var(--border);
            padding: 0 20px;
            height: 68px;
            display: flex;
            align-items: center;
            gap: 14px;
            flex-shrink: 0;
            z-index: 100;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        }

        .back-btn {
            width: 40px; height: 40px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: var(--text);
            text-decoration: none;
            transition: all var(--transition);
            flex-shrink: 0;
        }
        .back-btn:hover { background: var(--primary-soft); color: var(--wa-teal); }
        .back-btn svg {
            width: 20px; height: 20px;
            stroke: currentColor; stroke-width: 2;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
        }

        .header-avatar-wrap {
            position: relative;
            flex-shrink: 0;
        }

        .header-avatar {
            width: 44px; height: 44px;
            border-radius: 50%;
            object-fit: cover;
            background: linear-gradient(135deg, var(--primary-soft), var(--primary));
            display: flex; align-items: center; justify-content: center;
            font-family: 'Inter', sans-serif;
            font-size: 1rem;
            font-weight: 700;
            color: #fff;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        .header-online {
            width: 12px; height: 12px;
            background: var(--green);
            border: 2.5px solid var(--surface);
            border-radius: 50%;
            position: absolute;
            bottom: 0;
            right: 0;
            box-shadow: 0 1px 4px rgba(37,211,102,0.4);
        }

        .header-info {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 2px;
        }

        .header-name {
            font-weight: 700;
            font-size: 1rem;
            color: var(--text);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            letter-spacing: -0.01em;
        }

        .header-status {
            font-size: 0.8rem;
            color: var(--text-muted);
            font-weight: 500;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }

        .header-action-btn {
            width: 40px; height: 40px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: var(--text-muted);
            text-decoration: none;
            transition: all var(--transition);
            border: none;
            background: transparent;
            cursor: pointer;
        }
        .header-action-btn:hover { background: var(--primary-soft); color: var(--wa-teal); }
        .header-action-btn svg {
            width: 20px; height: 20px;
            stroke: currentColor; stroke-width: 2;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
        }

        /* ═══ MESSAGES AREA ══════════════════════════════════ */
        .messages-area {
            flex: 1;
            overflow-y: auto;
            overflow-x: hidden;
            padding: 20px 24px;
            display: flex;
            flex-direction: column;
            gap: 2px;
            -webkit-overflow-scrolling: touch;
            background: var(--chat-bg);
            position: relative;
        }

        /* Subtle background pattern */
        .messages-area::before {
            content: '';
            position: absolute;
            inset: 0;
            background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23000000' fill-opacity='0.015'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
            pointer-events: none;
            z-index: 0;
        }

        /* Custom scrollbar */
        .messages-area::-webkit-scrollbar {
            width: 6px;
        }
        .messages-area::-webkit-scrollbar-track {
            background: transparent;
        }
        .messages-area::-webkit-scrollbar-thumb {
            background: rgba(0,0,0,0.15);
            border-radius: 3px;
        }
        .messages-area::-webkit-scrollbar-thumb:hover {
            background: rgba(0,0,0,0.25);
        }

        /* Date divider */
        .date-divider {
            text-align: center;
            margin: 20px 0 12px;
            position: sticky;
            top: 8px;
            z-index: 10;
        }
        .date-divider span {
            display: inline-block;
            padding: 6px 16px;
            background: rgba(255,255,255,0.9);
            backdrop-filter: blur(8px);
            border-radius: 16px;
            font-size: 0.78rem;
            font-weight: 600;
            color: var(--text-muted);
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            border: 1px solid rgba(0,0,0,0.04);
        }

        /* Message row */
        .msg-row {
            display: flex;
            width: 100%;
            margin-bottom: 2px;
            position: relative;
            z-index: 1;
            animation: msgAppear 0.3s ease;
        }

        @keyframes msgAppear {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .msg-row.me { justify-content: flex-end; }
        .msg-row.them { justify-content: flex-start; }

        /* First message in a group gets more top margin */
        .msg-row.first { margin-top: 10px; }

        /* Message bubble */
        .msg-bubble {
            max-width: 70%;
            padding: 10px 14px;
            border-radius: 18px;
            font-size: 0.92rem;
            line-height: 1.5;
            position: relative;
            word-wrap: break-word;
            transition: transform 0.15s ease;
        }

        .msg-row.me .msg-bubble {
            background: var(--msg-me-bg);
            color: var(--msg-me-text);
            border-bottom-right-radius: 4px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.08);
        }

        .msg-row.them .msg-bubble {
            background: var(--msg-them-bg);
            color: var(--msg-them-text);
            border-bottom-left-radius: 4px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }

        /* Consecutive messages: remove sharp corner on the "inner" side */
        .msg-row.me + .msg-row.me .msg-bubble {
            border-bottom-right-radius: 18px;
        }
        .msg-row.me.last-in-group .msg-bubble {
            border-bottom-right-radius: 4px;
        }

        .msg-row.them + .msg-row.them .msg-bubble {
            border-bottom-left-radius: 18px;
        }
        .msg-row.them.last-in-group .msg-bubble {
            border-bottom-left-radius: 4px;
        }

        /* Message text */
        .msg-text {
            margin-bottom: 4px;
        }

        /* Timestamp inside bubble */
        .msg-meta {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 5px;
            margin-top: 2px;
        }

        .msg-time {
            font-size: 0.7rem;
            opacity: 0.6;
            font-weight: 500;
        }

        .msg-read {
            font-size: 0.72rem;
            opacity: 0.5;
            letter-spacing: -1px;
        }
        .msg-read.read { opacity: 0.9; color: var(--green); }

        /* Empty state */
        .empty-chat {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 60px 20px;
            color: var(--text-muted);
            gap: 16px;
            position: relative;
            z-index: 1;
        }

        .empty-chat-icon {
            width: 80px; height: 80px;
            background: var(--surface);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 2rem;
            box-shadow: var(--shadow);
        }

        .empty-chat-title {
            font-size: 1.1rem; font-weight: 700; color: var(--text);
        }

        .empty-chat-text {
            font-size: 0.9rem; max-width: 260px; line-height: 1.6;
        }

        /* ═══ INPUT AREA ═══════════════════════════════════ */
        .input-area {
            background: var(--surface);
            border-top: 1px solid var(--border);
            padding: 12px 20px 16px;
            flex-shrink: 0;
            z-index: 100;
            box-shadow: 0 -2px 8px rgba(0,0,0,0.04);
        }

        .input-form {
            display: flex;
            align-items: flex-end;
            gap: 12px;
            max-width: 900px;
            margin: 0 auto;
        }

        .input-wrap {
            flex: 1;
            background: var(--bg);
            border-radius: 24px;
            padding: 12px 20px;
            border: 1.5px solid var(--border);
            transition: all var(--transition);
            display: flex;
            align-items: flex-end;
            gap: 10px;
        }
        .input-wrap:focus-within {
            border-color: var(--wa-green);
            box-shadow: 0 0 0 3px rgba(37,211,102,0.12);
            background: #fff;
        }

        .input-wrap textarea {
            flex: 1;
            border: none;
            background: transparent;
            font-family: 'Inter', sans-serif;
            font-size: 0.95rem;
            color: var(--text);
            resize: none;
            outline: none;
            max-height: 120px;
            line-height: 1.5;
            min-height: 24px;
        }
        .input-wrap textarea::placeholder { color: #b0aba3; }

        .btn-attach {
            width: 36px; height: 36px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: var(--text-muted);
            background: transparent;
            border: none;
            cursor: pointer;
            transition: all var(--transition);
            flex-shrink: 0;
            padding: 0;
        }
        .btn-attach:hover { color: var(--wa-teal); background: var(--primary-soft); }
        .btn-attach svg {
            width: 20px; height: 20px;
            stroke: currentColor; stroke-width: 2;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
        }

        .btn-send {
            width: 48px; height: 48px;
            border-radius: 50%;
            background: var(--wa-teal);
            color: #fff;
            border: none;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
            transition: all var(--transition);
            box-shadow: 0 4px 14px rgba(7,94,84,0.25);
        }
        .btn-send:hover {
            background: var(--wa-teal-dark);
            transform: scale(1.05);
            box-shadow: 0 6px 20px rgba(7,94,84,0.35);
        }
        .btn-send:active { transform: scale(0.95); }
        .btn-send svg {
            width: 20px; height: 20px;
            fill: none; stroke: #fff; stroke-width: 2;
            stroke-linecap: round; stroke-linejoin: round;
            margin-left: 2px;
        }

        /* Typing indicator */
        .typing-indicator {
            display: none;
            align-items: center;
            gap: 4px;
            padding: 10px 14px;
            background: var(--msg-them-bg);
            border-radius: 18px;
            border-bottom-left-radius: 4px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            width: fit-content;
            margin-bottom: 8px;
            position: relative;
            z-index: 1;
        }
        .typing-indicator.show { display: flex; }

        .typing-dot {
            width: 7px; height: 7px;
            background: var(--text-muted);
            border-radius: 50%;
            animation: typingBounce 1.4s infinite ease-in-out both;
        }
        .typing-dot:nth-child(1) { animation-delay: -0.32s; }
        .typing-dot:nth-child(2) { animation-delay: -0.16s; }

        @keyframes typingBounce {
            0%, 80%, 100% { transform: scale(0.6); opacity: 0.5; }
            40% { transform: scale(1); opacity: 1; }
        }

        /* ═══ RESPONSIVE ═══════════════════════════════════ */
        @media (max-width: 480px) {
            .msg-bubble { max-width: 80%; padding: 8px 12px; }
            .chat-header { padding: 0 14px; height: 60px; }
            .messages-area { padding: 14px 16px; }
            .input-area { padding: 10px 14px 12px; }
            .header-avatar { width: 40px; height: 40px; }
            .header-name { font-size: 0.95rem; }
        }
    </style>
</head>
<body>

<!-- ═══════════════════════════════════════════
     CHAT HEADER
     ═══════════════════════════════════════════ -->
<header class="chat-header">
    <a href="messages.php" class="back-btn" aria-label="Back to messages">
        <svg viewBox="0 0 24 24"><path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/></svg>
    </a>

    <div class="header-avatar-wrap">
        <?php if (!empty($other_user['profile_photo'])): ?>
            <img src="uploads/profiles/<?= htmlspecialchars($other_user['profile_photo'], ENT_QUOTES, 'UTF-8') ?>"
                 alt="" class="header-avatar">
        <?php else: ?>
            <div class="header-avatar">
                <?= strtoupper(substr($other_user['name'], 0, 1)) ?>
            </div>
        <?php endif; ?>
        <div class="header-online"></div>
    </div>

    <div class="header-info">
        <div class="header-name"><?= htmlspecialchars($other_user['name'], ENT_QUOTES, 'UTF-8') ?></div>
        <div class="header-status">Last seen recently</div>
    </div>

    <div class="header-actions">
        <a href="worker-profile.php?id=<?= (int)$other_user_id ?>" class="header-action-btn" title="View Profile">
            <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        </a>
    </div>
</header>

<!-- ═══════════════════════════════════════════
     MESSAGES AREA
     ═══════════════════════════════════════════ -->
<div class="messages-area" id="messagesArea">
    <?php if (empty($messages)): ?>
        <div class="empty-chat">
            <div class="empty-chat-icon">👋</div>
            <h3 class="empty-chat-title">Start a conversation</h3>
            <p class="empty-chat-text">Send a message to <?= htmlspecialchars($other_user['name'], ENT_QUOTES, 'UTF-8') ?> to get started!</p>
        </div>
    <?php else: ?>
        <?php
        $prev_date = '';
        $prev_sender = null;

        for ($i = 0; $i < count($messages); $i++):
            $msg = $messages[$i];
            $is_me = ($msg['sender_id'] == $current_user_id);
            $msg_date = formatDateDivider($msg['time']);
            $show_date = ($msg_date !== $prev_date);
            $prev_date = $msg_date;

            $is_first = ($prev_sender !== $msg['sender_id']);
            $is_last = ($i === count($messages) - 1 || $messages[$i + 1]['sender_id'] !== $msg['sender_id']);
            $prev_sender = $msg['sender_id'];

            $row_class = ($is_me ? 'me' : 'them') . ($is_first ? ' first' : '') . ($is_last ? ' last-in-group' : '');
        ?>
            <?php if ($show_date): ?>
                <div class="date-divider"><span><?= $msg_date ?></span></div>
            <?php endif; ?>

            <div class="msg-row <?= $row_class ?>">
                <div class="msg-bubble">
                    <p class="msg-text"><?= nl2br(htmlspecialchars($msg['text'], ENT_QUOTES, 'UTF-8'), false) ?></p>
                    <div class="msg-meta">
                        <span class="msg-time"><?= formatChatTime($msg['time']) ?></span>
                        <?php if ($is_me): ?>
                            <span class="msg-read <?= $msg['is_read'] ? 'read' : '' ?>">
                                <?= $msg['is_read'] ? '✓✓' : '✓' ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endfor; ?>
    <?php endif; ?>

    <!-- Typing indicator (hidden by default) -->
    <div class="typing-indicator" id="typingIndicator">
        <div class="typing-dot"></div>
        <div class="typing-dot"></div>
        <div class="typing-dot"></div>
    </div>
</div>

<!-- ═══════════════════════════════════════════
     INPUT AREA
     ═══════════════════════════════════════════ -->
<div class="input-area">
    <form class="input-form" action="send_message.php" method="POST" id="chatForm">
        <input type="hidden" name="receiver_id" value="<?= (int)$other_user_id ?>">
        <div class="input-wrap">
            <button type="button" class="btn-attach" title="Attach file">
                <svg viewBox="0 0 24 24"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
            </button>
            <textarea
                id="messageInput"
                name="message"
                placeholder="Type a message..."
                rows="1"
                required
            ></textarea>
        </div>
        <button type="submit" class="btn-send" aria-label="Send message">
            <svg viewBox="0 0 24 24"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>
        </button>
    </form>
</div>

<script>
(function() {
    'use strict';

    const messagesArea = document.getElementById('messagesArea');
    const messageInput = document.getElementById('messageInput');
    const chatForm     = document.getElementById('chatForm');

    // Auto-scroll to bottom on load
    if (messagesArea) {
        messagesArea.scrollTop = messagesArea.scrollHeight;
    }

    // Auto-resize textarea
    if (messageInput) {
        messageInput.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = Math.min(this.scrollHeight, 120) + 'px';
        });

        // Enter to send (Shift+Enter for new line)
        messageInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                if (this.value.trim() !== '') {
                    chatForm.submit();
                }
            }
        });

        // Focus input on load
        messageInput.focus();
    }

    // Keep scroll at bottom after form submit
    if (chatForm) {
        chatForm.addEventListener('submit', function() {
            setTimeout(function() {
                if (messageInput) {
                    messageInput.value = '';
                    messageInput.style.height = 'auto';
                    messageInput.focus();
                }
            }, 10);
        });
    }
})();
</script>

<!-- FIX: Real-time message polling — checks for new messages every 5 seconds -->
<script>
setInterval(() => {
    fetch('check_new_messages.php?with=<?= (int)$other_user_id ?>')
        .then(r => r.json())
        .then(data => {
            if (data.new) location.reload();
        })
        .catch(() => {});
}, 5000);
</script>

</body>
</html>