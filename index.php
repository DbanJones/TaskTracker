<?php
$storagePath = __DIR__ . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'tasks.json';

function tt_default_streaks() {
  return [
    'david' => ['current' => 0, 'longest' => 0, 'lastDate' => null],
    'sammy' => ['current' => 0, 'longest' => 0, 'lastDate' => null],
  ];
}

function tt_default_state() {
  return [
    'tasks' => [],
    'completedTasks' => [],
    'categories' => [],
    'categoryRules' => [],
    'ownerKeywords' => [],
    'lastRecurringCheck' => null,
    'streaks' => tt_default_streaks(),
  ];
}

function tt_normalize_streaks($input) {
  $defaults = tt_default_streaks();
  if (!is_array($input)) {
    return $defaults;
  }

  foreach ($defaults as $user => $streak) {
    if (!isset($input[$user]) || !is_array($input[$user])) {
      $input[$user] = $streak;
      continue;
    }
    $current = isset($input[$user]['current']) ? (int)$input[$user]['current'] : 0;
    $longest = isset($input[$user]['longest']) ? (int)$input[$user]['longest'] : 0;
    $lastDate = isset($input[$user]['lastDate']) && is_string($input[$user]['lastDate']) ? $input[$user]['lastDate'] : null;

    if ($current < 0) $current = 0;
    if ($longest < 0) $longest = 0;

    $input[$user] = [
      'current' => $current,
      'longest' => max($current, $longest),
      'lastDate' => $lastDate,
    ];
  }

  return $input;
}

function tt_load_state($path) {
  if (!file_exists($path)) {
    return tt_default_state();
  }

  $contents = @file_get_contents($path);
  if ($contents === false) {
    return tt_default_state();
  }

  $data = json_decode($contents, true);
  if (!is_array($data)) {
    return tt_default_state();
  }

  $defaults = tt_default_state();
  foreach ($defaults as $key => $value) {
    if (!array_key_exists($key, $data)) {
      $data[$key] = $value;
    }
  }

  if (!is_array($data['tasks'])) {
    $data['tasks'] = [];
  }
  if (!is_array($data['completedTasks'])) {
    $data['completedTasks'] = [];
  }
  if (!is_array($data['categories'])) {
    $data['categories'] = [];
  }
  if (!is_array($data['categoryRules'])) {
    $data['categoryRules'] = [];
  }
  if (!is_array($data['ownerKeywords'])) {
    $data['ownerKeywords'] = [];
  }
  if (!is_string($data['lastRecurringCheck'])) {
    $data['lastRecurringCheck'] = null;
  }
  $data['streaks'] = tt_normalize_streaks($data['streaks'] ?? null);

  return $data;
}

function tt_write_state($path, $data) {
  $dir = dirname($path);
  if (!is_dir($dir)) {
    if (!mkdir($dir, 0755, true)) {
      return false;
    }
  }

  $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
  if ($json === false) {
    return false;
  }

  return file_put_contents($path, $json, LOCK_EX) !== false;
}

function tt_send_json($payload, $status = 200) {
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  header('X-Content-Type-Options: nosniff');
  echo json_encode($payload);
  exit;
}

$action = isset($_GET['action']) ? $_GET['action'] : null;

if ($action === 'load') {
  tt_send_json(tt_load_state($storagePath));
}

if ($action === 'save') {
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tt_send_json(['error' => 'Method not allowed'], 405);
  }

  $raw = file_get_contents('php://input');
  $payload = json_decode($raw, true);
  if (!is_array($payload)) {
    tt_send_json(['error' => 'Invalid JSON'], 400);
  }

  $state = tt_default_state();
  $state['tasks'] = array_values(is_array($payload['tasks'] ?? null) ? $payload['tasks'] : []);
  $state['completedTasks'] = array_values(is_array($payload['completedTasks'] ?? null) ? $payload['completedTasks'] : []);
  $state['categories'] = array_values(is_array($payload['categories'] ?? null) ? $payload['categories'] : []);
  $state['categoryRules'] = is_array($payload['categoryRules'] ?? null) ? $payload['categoryRules'] : [];
  $state['ownerKeywords'] = is_array($payload['ownerKeywords'] ?? null) ? $payload['ownerKeywords'] : [];
  $state['lastRecurringCheck'] = is_string($payload['lastRecurringCheck'] ?? null) ? $payload['lastRecurringCheck'] : null;
  $state['streaks'] = tt_normalize_streaks($payload['streaks'] ?? null);

  if (!tt_write_state($storagePath, $state)) {
    tt_send_json(['error' => 'Failed to write storage'], 500);
  }

  tt_send_json(['ok' => true]);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Task Tracker - David & Sammy</title>
  <link rel="icon" type="image/svg+xml" href="favicon.svg">
  <link rel="shortcut icon" href="favicon.svg">
  <script src="https://cdnjs.cloudflare.com/ajax/libs/react/18.2.0/umd/react.production.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/react-dom/18.2.0/umd/react-dom.production.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/babel-standalone/7.23.5/babel.min.js"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    
    body {
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
      background: linear-gradient(135deg, #f8fafc 0%, #ffffff 50%, #eef2ff 100%);
      min-height: 100vh;
      color: #1f2937;
      line-height: 1.5;
      overflow-x: hidden;
    }

    /* Animations */
    @keyframes confetti {
      0% { transform: translate(-50%, -50%) scale(1); opacity: 1; }
      100% { transform: translate(calc(-50% + var(--tx)), calc(-50% + var(--ty))) scale(0); opacity: 0; }
    }
    @keyframes modal-in {
      0% { opacity: 0; transform: scale(0.95) translateY(10px); }
      100% { opacity: 1; transform: scale(1) translateY(0); }
    }
    @keyframes toast-in {
      0% { opacity: 0; transform: translateX(-50%) translateY(20px); }
      100% { opacity: 1; transform: translateX(-50%) translateY(0); }
    }
    @keyframes fade-in {
      0% { opacity: 0; }
      100% { opacity: 1; }
    }
    @keyframes pulse {
      0%, 100% { opacity: 1; }
      50% { opacity: 0.6; }
    }
    @keyframes completion-pop {
      0% { opacity: 0; transform: translateX(-50%) scale(0.9) translateY(-6px); }
      100% { opacity: 1; transform: translateX(-50%) scale(1) translateY(0); }
    }
    @keyframes completion-glow {
      0%, 100% { box-shadow: 0 20px 35px -15px rgba(245, 158, 11, 0.5); }
      50% { box-shadow: 0 30px 45px -10px rgba(245, 158, 11, 0.65); }
    }
    @keyframes streak-pop {
      0% { opacity: 0; transform: translateX(-50%) scale(0.88) translateY(-8px); }
      100% { opacity: 1; transform: translateX(-50%) scale(1) translateY(0); }
    }
    @keyframes streak-popup-glow {
      0%, 100% { box-shadow: 0 30px 50px -20px rgba(245, 158, 11, 0.45); }
      50% { box-shadow: 0 40px 60px -18px rgba(245, 158, 11, 0.7); }
    }
    .animate-confetti { animation: confetti 0.6s ease-out forwards; }
    .animate-modal-in { animation: modal-in 0.2s ease-out; }
    .animate-toast-in { animation: toast-in 0.3s ease-out; }
    .animate-fade-in { animation: fade-in 0.2s ease-out; }
    .animate-pulse { animation: pulse 2s ease-in-out infinite; }

    /* Tooltip */
    .tooltip-container {
      display: inline-flex;
    }
    .tooltip {
      position: fixed;
      background: #1f2937;
      color: white;
      padding: 0.5rem 0.75rem;
      border-radius: 0.5rem;
      font-size: 0.75rem;
      font-weight: 500;
      white-space: nowrap;
      opacity: 0;
      visibility: hidden;
      transition: opacity 0.15s ease;
      z-index: 9999;
      pointer-events: none;
    }
    .tooltip-visible {
      opacity: 1;
      visibility: visible;
    }
    .tooltip::after {
      content: '';
      position: absolute;
      top: 100%;
      left: 50%;
      transform: translateX(-50%);
      border: 6px solid transparent;
      border-top-color: #1f2937;
    }
    .tooltip.tooltip-right {
      transform: translateY(-50%);
    }
    .tooltip.tooltip-right::after {
      top: 50%;
      left: -6px;
      transform: translateY(-50%);
      border: 6px solid transparent;
      border-right-color: #1f2937;
    }

    /* Header */
    .header {
      background: rgba(255, 255, 255, 0.8);
      backdrop-filter: blur(12px);
      border-bottom: 1px solid rgba(229, 231, 235, 0.5);
      position: sticky;
      top: 0;
      z-index: 40;
    }
    .header-inner {
      max-width: 80rem;
      margin: 0 auto;
      padding: 0 1.5rem;
    }
    .header-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      height: 4rem;
    }
    .logo {
      display: flex;
      align-items: center;
      gap: 0.75rem;
    }
    .logo-icon {
      width: 2.5rem;
      height: 2.5rem;
      background: linear-gradient(135deg, #6366f1, #9333ea);
      border-radius: 0.75rem;
      display: flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 10px 15px -3px rgba(99, 102, 241, 0.3);
      color: white;
    }
    .logo-text h1 {
      font-size: 1.125rem;
      font-weight: 700;
      color: #111827;
    }
    .logo-text p {
      font-size: 0.75rem;
      color: #6b7280;
    }
    .header-actions {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .header-action-group {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .view-toggle {
      display: flex;
      background: #f3f4f6;
      border-radius: 0.75rem;
      padding: 0.25rem;
    }
    .view-btn {
      padding: 0.375rem 0.75rem;
      border-radius: 0.5rem;
      font-size: 0.875rem;
      font-weight: 500;
      border: none;
      cursor: pointer;
      transition: all 0.15s;
      background: transparent;
      color: #6b7280;
    }
    .view-btn.active {
      background: white;
      box-shadow: 0 1px 3px rgba(0,0,0,0.1);
      color: #111827;
    }
    .user-toggle {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .user-label {
      font-size: 0.7rem;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: #6b7280;
      font-weight: 600;
    }
    .user-switch {
      display: flex;
      background: #f3f4f6;
      border-radius: 0.75rem;
      padding: 0.25rem;
    }
    .user-btn {
      padding: 0.375rem 0.75rem;
      border-radius: 0.5rem;
      font-size: 0.875rem;
      font-weight: 600;
      border: none;
      cursor: pointer;
      transition: all 0.15s;
      background: transparent;
      color: #6b7280;
    }
    .user-btn.active {
      background: white;
      box-shadow: 0 1px 3px rgba(0,0,0,0.1);
      color: #111827;
    }
    .user-btn.user-david.active {
      background: #dbeafe;
      color: #1d4ed8;
      box-shadow: 0 8px 18px -12px rgba(37, 99, 235, 0.6);
    }
    .user-btn.user-sammy.active {
      background: #fce7f3;
      color: #be185d;
      box-shadow: 0 8px 18px -12px rgba(219, 39, 119, 0.55);
    }
    .icon-btn {
      padding: 0.625rem;
      border-radius: 0.75rem;
      border: none;
      background: transparent;
      cursor: pointer;
      color: #6b7280;
      transition: all 0.15s;
    }
    .icon-btn:hover {
      background: #f3f4f6;
      color: #374151;
    }
    .new-task-btn {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.625rem 1.25rem;
      background: linear-gradient(135deg, #6366f1, #9333ea);
      color: white;
      border: none;
      border-radius: 0.75rem;
      font-weight: 600;
      font-size: 0.875rem;
      cursor: pointer;
      box-shadow: 0 10px 15px -3px rgba(99, 102, 241, 0.3);
      transition: all 0.2s;
    }
    .new-task-btn:hover {
      box-shadow: 0 20px 25px -5px rgba(99, 102, 241, 0.4);
      transform: translateY(-1px);
    }

    /* Tabs */
    .tabs {
      display: flex;
      gap: 0.25rem;
      overflow-x: auto;
      padding-bottom: 1px;
    }
    .tab {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.75rem 1rem;
      font-weight: 500;
      font-size: 0.875rem;
      white-space: nowrap;
      border: none;
      background: transparent;
      cursor: pointer;
      border-bottom: 2px solid transparent;
      color: #6b7280;
      transition: all 0.15s;
    }
    .tab:hover {
      color: #374151;
    }
    .tab.active {
      border-bottom-color: #6366f1;
      color: #6366f1;
    }
    .tab-count {
      padding: 0.125rem 0.5rem;
      border-radius: 9999px;
      font-size: 0.75rem;
      font-weight: 600;
      background: #f3f4f6;
      color: #6b7280;
    }
    .tab.active .tab-count {
      background: #e0e7ff;
      color: #4338ca;
    }

    /* Main */
    .main {
      max-width: 80rem;
      margin: 0 auto;
      padding: 1.5rem;
    }
    .content {
      display: flex;
      flex-direction: column;
      gap: 1.25rem;
    }
    .content > * {
      min-width: 0;
    }

    /* Board */
    .board {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 1rem;
      min-width: 0;
    }
    .board-column {
      background: #f9fafb;
      border: 1px solid #e5e7eb;
      border-radius: 1rem;
      padding: 0.75rem;
      display: flex;
      flex-direction: column;
      min-height: 12rem;
      transition: border-color 0.2s ease, background 0.2s ease;
      min-width: 0;
    }
    .board-column.drag-over {
      border-color: #6366f1;
      background: #eef2ff;
    }
    .board-column-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 0.25rem 0.5rem 0.75rem;
      width: 100%;
      background: transparent;
      border: none;
      text-align: left;
      cursor: pointer;
      font: inherit;
      color: inherit;
      gap: 0.5rem;
    }
    .board-column-header:focus {
      outline: 2px solid #c7d2fe;
      outline-offset: 2px;
      border-radius: 0.75rem;
    }
    .board-column-title {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      flex-wrap: wrap;
    }
    .board-column-meta {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .board-column-caret {
      font-weight: 700;
      color: #9ca3af;
    }
    .board-column-name {
      font-weight: 600;
      color: #111827;
    }
    .board-column-count {
      padding: 0.125rem 0.5rem;
      border-radius: 9999px;
      font-size: 0.75rem;
      font-weight: 600;
      background: #e5e7eb;
      color: #374151;
    }
    .board-column-body {
      display: flex;
      flex-direction: column;
      gap: 0.75rem;
      flex: 1;
      min-width: 0;
    }
    .board-empty {
      border: 1px dashed #e5e7eb;
      border-radius: 0.75rem;
      padding: 1rem;
      text-align: center;
      color: #9ca3af;
      font-size: 0.875rem;
    }
    .task-card.draggable {
      cursor: grab;
    }
    .task-card.dragging {
      opacity: 0.5;
      cursor: grabbing;
    }
    .list-view {
      display: flex;
      flex-direction: column;
      gap: 1rem;
      min-width: 0;
    }
    .list-empty {
      border: 1px dashed #e5e7eb;
      border-radius: 0.75rem;
      padding: 1rem;
      text-align: center;
      color: #9ca3af;
      font-size: 0.875rem;
      background: #f9fafb;
    }
    @media (max-width: 900px) {
      .board { grid-template-columns: 1fr; }
    }

    /* Top Tasks Preview */
    .top-tasks-section {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 1rem;
    }
    @media (max-width: 640px) {
      .top-tasks-section { grid-template-columns: 1fr; }
    }
    .top-tasks-card {
      background: white;
      border-radius: 1rem;
      border: 1px solid #f3f4f6;
      box-shadow: 0 1px 3px rgba(0,0,0,0.05);
      overflow: hidden;
    }
    .top-tasks-header {
      padding: 0.875rem 1rem;
      display: flex;
      align-items: center;
      gap: 0.5rem;
      font-weight: 600;
      font-size: 0.875rem;
      border-bottom: 1px solid #f3f4f6;
    }
    .top-tasks-header.david { background: #eff6ff; color: #1e40af; }
    .top-tasks-header.sammy { background: #fdf2f8; color: #9d174d; }
    .top-tasks-list {
      padding: 0.5rem;
    }
    .top-task-item {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      padding: 0.625rem 0.75rem;
      border-radius: 0.5rem;
      transition: all 0.15s;
    }
    .top-task-item:hover {
      background: #f9fafb;
    }
    .top-task-priority {
      display: flex;
      gap: 0.125rem;
      color: #fbbf24;
    }
    .top-task-icon {
      font-size: 1rem;
    }
    .top-task-title {
      flex: 1;
      font-size: 0.875rem;
      font-weight: 500;
      color: #374151;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .top-tasks-empty {
      padding: 1.5rem;
      text-align: center;
      color: #9ca3af;
      font-size: 0.875rem;
    }

    /* Quick Add Bar */
    .quick-add {
      background: white;
      border-radius: 1rem;
      box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.02);
      border: 1px solid #f3f4f6;
      overflow: hidden;
      transition: all 0.3s;
    }
    .quick-add-main {
      padding: 1rem;
      display: flex;
      align-items: center;
      gap: 0.75rem;
    }
    .quick-add-icon {
      width: 2.5rem;
      height: 2.5rem;
      border-radius: 0.75rem;
      background: linear-gradient(135deg, #6366f1, #9333ea);
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      flex-shrink: 0;
      box-shadow: 0 10px 15px -3px rgba(99, 102, 241, 0.3);
    }
    .quick-add-input {
      flex: 1;
      font-size: 1.125rem;
      border: none;
      outline: none;
      background: transparent;
      color: #111827;
    }
    .quick-add-input::placeholder {
      color: #9ca3af;
    }
    .quick-add-submit {
      padding: 0.5rem 1.25rem;
      background: linear-gradient(135deg, #6366f1, #9333ea);
      color: white;
      border: none;
      border-radius: 0.75rem;
      font-weight: 600;
      cursor: pointer;
      box-shadow: 0 10px 15px -3px rgba(99, 102, 241, 0.3);
      transition: all 0.2s;
    }
    .quick-add-submit:hover {
      box-shadow: 0 20px 25px -5px rgba(99, 102, 241, 0.4);
      transform: translateY(-1px);
    }
    .quick-add-options {
      padding: 0.75rem 1rem;
      border-top: 1px solid #f3f4f6;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 1rem;
      max-height: 0;
      opacity: 0;
      overflow: hidden;
      transition: all 0.3s;
    }
    .quick-add-options.expanded {
      max-height: 24rem;
      opacity: 1;
      padding: 0.75rem 1rem;
      overflow-y: auto;
    }
    .option-group {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .option-label {
      font-size: 0.75rem;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: #6b7280;
    }
    .option-pills {
      display: flex;
      gap: 0.25rem;
    }
    .option-pill {
      padding: 0.25rem 0.75rem;
      border-radius: 0.5rem;
      font-size: 0.875rem;
      font-weight: 500;
      border: none;
      cursor: pointer;
      transition: all 0.15s;
      background: #f3f4f6;
      color: #6b7280;
    }
    .option-pill.active {
      background: #e0e7ff;
      color: #4338ca;
    }
    .option-select {
      padding: 0.25rem 0.75rem;
      border-radius: 0.5rem;
      font-size: 0.875rem;
      background: #f3f4f6;
      color: #374151;
      border: none;
      cursor: pointer;
    }
    .category-suggestion {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.25rem 0.75rem;
      background: #fef3c7;
      border-radius: 0.5rem;
      font-size: 0.75rem;
      color: #92400e;
    }
    .category-suggestion button {
      background: #fbbf24;
      color: white;
      border: none;
      padding: 0.125rem 0.5rem;
      border-radius: 0.25rem;
      font-size: 0.75rem;
      font-weight: 600;
      cursor: pointer;
    }
    .owner-suggestion {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.25rem 0.75rem;
      background: #e0f2fe;
      border-radius: 0.5rem;
      font-size: 0.75rem;
      color: #0c4a6e;
    }
    .owner-suggestion button {
      background: #38bdf8;
      color: white;
      border: none;
      padding: 0.125rem 0.5rem;
      border-radius: 0.25rem;
      font-size: 0.75rem;
      font-weight: 600;
      cursor: pointer;
    }

    /* Filters */
    .filters {
      background: white;
      border-radius: 1rem;
      border: 1px solid #f3f4f6;
      box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.02);
      padding: 0.75rem 1rem;
      display: flex;
      flex-direction: column;
      gap: 0.75rem;
    }
    .filters-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
    }
    .filters-title {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 0.5rem;
      font-size: 0.875rem;
      font-weight: 600;
      color: #111827;
    }
    .filters-meta {
      font-size: 0.75rem;
      color: #6b7280;
      font-weight: 500;
    }
    .filters-status {
      background: #e0e7ff;
      color: #4338ca;
      border-radius: 9999px;
      padding: 0.125rem 0.5rem;
      font-size: 0.65rem;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      font-weight: 700;
    }
    .filters-toggle {
      padding: 0.4rem 0.75rem;
      border-radius: 0.75rem;
      border: 1px solid #e5e7eb;
      background: #f9fafb;
      color: #374151;
      font-weight: 600;
      font-size: 0.75rem;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      cursor: pointer;
      transition: all 0.15s;
    }
    .filters-toggle:hover {
      background: #f3f4f6;
    }
    .filters-body {
      display: grid;
      grid-template-columns: 1.4fr 1fr 1fr 1fr 1fr auto;
      gap: 0.75rem;
      align-items: center;
    }
    .filters.collapsed .filters-body {
      display: none;
    }
    .filter-group {
      display: flex;
      flex-direction: column;
      gap: 0.25rem;
    }
    .filter-label {
      font-size: 0.7rem;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: #6b7280;
      font-weight: 600;
    }
    .filter-input,
    .filter-select {
      width: 100%;
      padding: 0.5rem 0.75rem;
      border-radius: 0.75rem;
      border: 1px solid #e5e7eb;
      background: #f9fafb;
      color: #111827;
      font-size: 0.875rem;
      outline: none;
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }
    .filter-input:focus,
    .filter-select:focus {
      border-color: #6366f1;
      box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15);
      background: white;
    }
    .filter-clear {
      padding: 0.5rem 0.75rem;
      border-radius: 0.75rem;
      border: none;
      background: #111827;
      color: white;
      font-weight: 600;
      cursor: pointer;
      font-size: 0.875rem;
      transition: opacity 0.2s ease;
    }
    .filter-clear:disabled {
      opacity: 0.5;
      cursor: not-allowed;
    }
    .completion-hint {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.5rem;
      padding: 0.5rem 0.75rem;
      border-radius: 0.75rem;
      border: 1px dashed #a7f3d0;
      background: #ecfdf5;
      color: #065f46;
      font-size: 0.8125rem;
      font-weight: 500;
    }
    .completion-hint strong {
      font-weight: 700;
    }

    /* Relationships */
    .relationship-section {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 1rem;
    }
    .relationship-list {
      border: 1px solid #e5e7eb;
      border-radius: 0.75rem;
      background: #f9fafb;
      max-height: 10rem;
      overflow: auto;
      padding: 0.25rem;
    }
    .relationship-item {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.375rem 0.5rem;
      border-radius: 0.5rem;
      cursor: pointer;
      transition: background 0.15s ease;
    }
    .relationship-item:hover {
      background: #f3f4f6;
    }
    .relationship-item input {
      accent-color: #6366f1;
    }
    .relationship-title {
      font-size: 0.875rem;
      color: #111827;
      flex: 1;
    }
    .relationship-status {
      font-size: 0.7rem;
      font-weight: 600;
      color: #6b7280;
      background: #e5e7eb;
      padding: 0.125rem 0.5rem;
      border-radius: 999px;
    }
    .relationship-empty {
      padding: 0.5rem 0.75rem;
      color: #9ca3af;
      font-size: 0.875rem;
    }
    .badge-relationship {
      background: #eef2ff;
      color: #4338ca;
    }

    /* Task Card */
    .task-card {
      background: white;
      border-radius: 1rem;
      border: 1px solid #f3f4f6;
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
      transition: all 0.2s;
      overflow: hidden;
      position: relative;
      width: 100%;
      max-width: 100%;
    }
    .task-card:hover {
      border-color: #e5e7eb;
      box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.08);
    }
    .task-card.completing {
      transform: scale(0.95);
      opacity: 0.5;
    }
    .task-card-inner {
      padding: 1rem 1.25rem;
      display: flex;
      align-items: flex-start;
      gap: 1rem;
    }
    .task-card.has-category {
      border-left: 4px solid var(--category-color);
    }
    .task-check {
      flex-shrink: 0;
      width: 1.75rem;
      height: 1.75rem;
      border-radius: 50%;
      border: 2px solid #d1d5db;
      background: transparent;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      color: transparent;
      transition: all 0.2s;
      margin-top: 0.125rem;
    }
    .task-check:hover {
      border-color: #10b981;
      background: #ecfdf5;
      color: #10b981;
    }
    .task-check.disabled {
      cursor: not-allowed;
      opacity: 0.5;
    }
    .task-check.disabled:hover {
      border-color: #d1d5db;
      background: transparent;
      color: transparent;
    }
    .task-content {
      flex: 1;
      min-width: 0;
    }
    .task-header {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 0.75rem;
    }
    .task-title-row {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .task-category-icon {
      font-size: 1.125rem;
    }
    .task-title {
      font-weight: 600;
      color: #111827;
      line-height: 1.4;
    }
    .task-title.compact { font-size: 1rem; }
    .task-title.detailed { font-size: 1.125rem; }
    .task-desc {
      color: #6b7280;
      margin-top: 0.375rem;
      line-height: 1.5;
    }
    .quick-assign {
      display: flex;
      gap: 0.375rem;
      opacity: 0;
      transform: translateX(0.5rem);
      transition: all 0.2s;
    }
    .task-card:hover .quick-assign {
      opacity: 1;
      transform: translateX(0);
    }
    .quick-assign-btn {
      width: 2rem;
      height: 2rem;
      border-radius: 50%;
      background: #f3f4f6;
      border: none;
      cursor: pointer;
      font-size: 0.875rem;
      font-weight: 700;
      color: #6b7280;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: all 0.2s;
    }
    .quick-assign-btn:hover {
      background: #e0e7ff;
      color: #4338ca;
      transform: scale(1.1);
    }
    .task-meta {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.75rem;
      margin-top: 0.75rem;
    }
    .task-meta.compact { margin-top: 0.625rem; }
    .unassigned-warning {
      display: flex;
      align-items: center;
      gap: 0.375rem;
      padding: 0.25rem 0.625rem;
      background: #fef3c7;
      border-radius: 0.5rem;
      font-size: 0.75rem;
      font-weight: 500;
      color: #92400e;
    }

    /* Stars */
    .stars {
      display: flex;
      gap: 0.125rem;
    }
    .star {
      cursor: pointer;
      transition: all 0.15s;
      color: #d1d5db;
    }
    .star:hover { transform: scale(1.25); }
    .star.filled { color: #fbbf24; }
    .star.readonly { cursor: default; }
    .star.readonly:hover { transform: none; }

    /* Badges */
    .badge {
      padding: 0.25rem 0.625rem;
      border-radius: 0.5rem;
      font-size: 0.75rem;
      font-weight: 600;
      display: flex;
      align-items: center;
      gap: 0.375rem;
    }
    .badge-category {
      background: var(--badge-bg);
      color: var(--badge-color);
    }
    .badge-date {
      background: #f3f4f6;
      color: #6b7280;
    }
    .badge-date.overdue {
      background: #fef2f2;
      color: #dc2626;
    }
    .badge-recurring {
      background: #eef2ff;
      color: #6366f1;
    }
    .badge-link {
      background: #e0f2fe;
      color: #0369a1;
      text-decoration: none;
    }
    .badge-link:hover {
      background: #bae6fd;
    }

    /* Task Actions */
    .task-actions {
      display: flex;
      gap: 0.25rem;
      opacity: 0;
      transition: all 0.2s;
    }
    .task-card:hover .task-actions {
      opacity: 1;
    }
    .task-action {
      padding: 0.5rem;
      border-radius: 0.75rem;
      border: none;
      background: transparent;
      cursor: pointer;
      color: #9ca3af;
      transition: all 0.15s;
    }
    .task-action:hover {
      background: #f3f4f6;
      color: #6b7280;
    }
    .task-action.delete:hover {
      background: #fef2f2;
      color: #dc2626;
    }

    /* Completed Task */
    .completed-card {
      background: #f9fafb;
      border-radius: 1rem;
      border: 1px solid #f3f4f6;
      padding: 1rem;
      display: flex;
      align-items: center;
      gap: 1rem;
      transition: all 0.2s;
      width: 100%;
      max-width: 100%;
    }
    .completed-card:hover {
      background: #f3f4f6;
    }
    .completed-check {
      width: 1.75rem;
      height: 1.75rem;
      border-radius: 50%;
      background: #dcfce7;
      color: #16a34a;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }
    .completed-title-row {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .completed-title {
      font-weight: 500;
      color: #9ca3af;
      text-decoration: line-through;
    }
    .completed-meta {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      margin-top: 0.5rem;
    }
    .completed-meta span {
      font-size: 0.75rem;
      color: #9ca3af;
    }
    .restore-btn {
      padding: 0.5rem;
      border-radius: 0.75rem;
      border: none;
      background: transparent;
      cursor: pointer;
      color: #9ca3af;
      opacity: 0;
      transition: all 0.2s;
    }
    .completed-card:hover .restore-btn {
      opacity: 1;
    }
    .restore-btn:hover {
      background: white;
      color: #6b7280;
    }

    /* Empty State */
    .empty-state {
      text-align: center;
      padding: 4rem 1rem;
    }
    .empty-emoji {
      font-size: 4rem;
      margin-bottom: 1rem;
    }
    .empty-title {
      font-size: 1.25rem;
      font-weight: 700;
      color: #111827;
      margin-bottom: 0.5rem;
    }
    .empty-subtitle {
      color: #6b7280;
      margin-bottom: 1.5rem;
    }
    .empty-btn {
      padding: 0.75rem 1.5rem;
      background: linear-gradient(135deg, #6366f1, #9333ea);
      color: white;
      border: none;
      border-radius: 0.75rem;
      font-weight: 600;
      cursor: pointer;
      box-shadow: 0 10px 15px -3px rgba(99, 102, 241, 0.3);
      transition: all 0.2s;
    }
    .empty-btn:hover {
      transform: translateY(-2px);
    }

    /* Confetti */
    .confetti-container {
      position: absolute;
      inset: 0;
      pointer-events: none;
      overflow: visible;
      z-index: 10;
    }
    .confetti-particle {
      position: absolute;
      left: 50%;
      top: 50%;
      width: 0.5rem;
      height: 0.5rem;
      border-radius: 50%;
    }

    /* Modal */
    .modal-overlay {
      position: fixed;
      inset: 0;
      background: rgba(0, 0, 0, 0.4);
      backdrop-filter: blur(4px);
      display: flex;
      align-items: center;
      justify-content: center;
      z-index: 50;
      padding: 1rem;
    }
    .modal {
      background: white;
      border-radius: 1.5rem;
      box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
      width: 100%;
      max-width: 28rem;
      max-height: calc(100vh - 2rem);
      overflow: hidden;
      display: flex;
      flex-direction: column;
    }
    .task-modal {
      max-width: 42rem;
    }
    .modal-header {
      padding: 1.5rem;
      border-bottom: 1px solid #f3f4f6;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .modal-title {
      font-size: 1.25rem;
      font-weight: 700;
      color: #111827;
    }
    .modal-close {
      padding: 0.5rem;
      border-radius: 0.75rem;
      border: none;
      background: transparent;
      cursor: pointer;
      color: #9ca3af;
      transition: all 0.15s;
    }
    .modal-close:hover {
      background: #f3f4f6;
      color: #6b7280;
    }
    .modal-body {
      padding: 1.5rem;
      display: flex;
      flex-direction: column;
      gap: 1.25rem;
      overflow-y: auto;
      flex: 1;
      min-height: 0;
    }
    .form-group label {
      display: block;
      font-size: 0.875rem;
      font-weight: 600;
      color: #374151;
      margin-bottom: 0.5rem;
    }
    .form-input {
      width: 100%;
      padding: 0.75rem 1rem;
      background: #f9fafb;
      border: none;
      border-radius: 0.75rem;
      font-size: 1rem;
      color: #111827;
      outline: none;
      transition: all 0.15s;
    }
    .form-input:focus {
      box-shadow: 0 0 0 2px #6366f1;
    }
    .form-input::placeholder {
      color: #9ca3af;
    }
    textarea.form-input {
      resize: none;
      font-family: inherit;
    }
    .form-row {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 1rem;
    }
    .star-input {
      background: #f9fafb;
      border-radius: 0.75rem;
      padding: 0.75rem 1rem;
    }
    .form-select {
      width: 100%;
      padding: 0.75rem 1rem;
      background: #f9fafb;
      border: none;
      border-radius: 0.75rem;
      font-size: 1rem;
      color: #111827;
      cursor: pointer;
      outline: none;
    }
    .form-select:focus {
      box-shadow: 0 0 0 2px #6366f1;
    }
    .checkbox-group {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      padding: 1rem;
      border-radius: 0.75rem;
      cursor: pointer;
      transition: all 0.15s;
      background: #f9fafb;
    }
    .checkbox-group:hover {
      background: #f3f4f6;
    }
    .checkbox-group.checked {
      background: #eef2ff;
    }
    .checkbox-box {
      width: 1.25rem;
      height: 1.25rem;
      border-radius: 0.375rem;
      border: 2px solid #d1d5db;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: all 0.15s;
      color: white;
      flex-shrink: 0;
    }
    .checkbox-group.checked .checkbox-box {
      background: #6366f1;
      border-color: #6366f1;
    }
    .checkbox-label {
      font-weight: 500;
      color: #374151;
    }
    .checkbox-group.checked .checkbox-label {
      color: #312e81;
    }
    .checkbox-hint {
      font-size: 0.75rem;
      color: #6b7280;
      margin-top: 0.125rem;
    }
    .form-actions {
      display: flex;
      gap: 0.75rem;
      padding-top: 0.5rem;
      flex-wrap: wrap;
    }
    .btn {
      flex: 1;
      padding: 0.75rem 1.5rem;
      border-radius: 0.75rem;
      font-weight: 600;
      font-size: 1rem;
      cursor: pointer;
      transition: all 0.15s;
      border: none;
    }
    .btn-secondary {
      background: #f3f4f6;
      color: #374151;
    }
    .btn-secondary:hover {
      background: #e5e7eb;
    }
    .btn-primary {
      background: linear-gradient(135deg, #6366f1, #9333ea);
      color: white;
      box-shadow: 0 10px 15px -3px rgba(99, 102, 241, 0.3);
    }
    .btn-primary:hover {
      opacity: 0.9;
    }
    .btn-danger {
      background: #fee2e2;
      color: #b91c1c;
    }
    .btn-danger:hover {
      background: #fecaca;
    }
    .ai-suggestion {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.625rem 1rem;
      background: linear-gradient(135deg, #fef3c7, #fde68a);
      border-radius: 0.75rem;
      font-size: 0.875rem;
    }
    .ai-suggestion-icon {
      font-size: 1rem;
    }
    .ai-suggestion-text {
      flex: 1;
      color: #92400e;
    }
    .ai-suggestion-btn {
      padding: 0.375rem 0.75rem;
      background: #f59e0b;
      color: white;
      border: none;
      border-radius: 0.5rem;
      font-size: 0.75rem;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.15s;
    }
    .ai-suggestion-btn:hover {
      background: #d97706;
    }

    /* Category Modal */
    .category-list {
      max-height: 15rem;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
    }
    .category-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 0.75rem;
      background: #f9fafb;
      border-radius: 0.75rem;
    }
    .category-item-info {
      display: flex;
      align-items: center;
      gap: 0.75rem;
    }
    .category-color {
      width: 1rem;
      height: 1rem;
      border-radius: 50%;
    }
    .category-icon {
      font-size: 1rem;
    }
    .category-name {
      font-weight: 500;
      color: #374151;
    }
    .category-remove {
      padding: 0.375rem;
      border-radius: 0.5rem;
      border: none;
      background: transparent;
      cursor: pointer;
      color: #9ca3af;
      transition: all 0.15s;
    }
    .category-remove:hover {
      background: #fee2e2;
      color: #dc2626;
    }
    .category-add {
      display: flex;
      gap: 0.5rem;
    }
    .color-input {
      width: 3rem;
      height: 2.75rem;
      border-radius: 0.75rem;
      border: none;
      cursor: pointer;
    }
    .category-add-btn {
      padding: 0.75rem 1rem;
      background: linear-gradient(135deg, #6366f1, #9333ea);
      color: white;
      border: none;
      border-radius: 0.75rem;
      cursor: pointer;
      transition: all 0.15s;
    }
    .category-add-btn:hover {
      opacity: 0.9;
    }

    /* Suggestion rules modal */
    .suggestion-modal {
      max-width: 960px;
      width: min(960px, calc(100% - 2rem));
    }
    .suggestion-tabs {
      display: flex;
      gap: 0.5rem;
      background: #f3f4f6;
      padding: 0.35rem;
      border-radius: 999px;
    }
    .suggestion-tab {
      flex: 1;
      border: none;
      background: transparent;
      padding: 0.45rem 0.75rem;
      border-radius: 999px;
      font-weight: 700;
      font-size: 0.8rem;
      color: #6b7280;
      cursor: pointer;
      transition: all 0.15s ease;
    }
    .suggestion-tab.active {
      background: white;
      color: #111827;
      box-shadow: 0 6px 12px -10px rgba(15, 23, 42, 0.4);
    }
    .suggestion-note {
      margin-top: 0.75rem;
      font-size: 0.75rem;
      color: #6b7280;
    }
    .suggestion-list {
      margin-top: 1rem;
      display: flex;
      flex-direction: column;
      gap: 1rem;
      max-height: 50vh;
      overflow: auto;
      padding-right: 0.25rem;
    }
    .suggestion-card {
      border: 1px solid #e5e7eb;
      border-radius: 0.85rem;
      background: #f9fafb;
      padding: 0.85rem;
    }
    .suggestion-card-header {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      font-weight: 700;
      color: #111827;
    }
    .suggestion-fields {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
      gap: 0.75rem;
      margin-top: 0.75rem;
    }
    .suggestion-fields-single {
      grid-template-columns: 1fr;
    }
    .suggestion-field label {
      display: block;
      font-size: 0.7rem;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: #6b7280;
      font-weight: 700;
      margin-bottom: 0.35rem;
    }
    .suggestion-input {
      width: 100%;
      min-height: 2.6rem;
      padding: 0.5rem 0.6rem;
      border-radius: 0.65rem;
      border: 1px solid #e5e7eb;
      background: white;
      color: #111827;
      font-size: 0.85rem;
      outline: none;
      resize: vertical;
    }
    .suggestion-input:focus {
      border-color: #6366f1;
      box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15);
    }
    .suggestion-actions {
      margin-top: 1.25rem;
      display: flex;
      justify-content: flex-end;
      gap: 0.75rem;
    }
    .suggestion-toolbar {
      margin-top: 0.75rem;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      flex-wrap: wrap;
    }
    .suggestion-toolbar .suggestion-note {
      margin-top: 0;
      flex: 1 1 320px;
    }
    .suggestion-generate-btn {
      flex: 0 0 auto;
      padding: 0.5rem 0.9rem;
      font-size: 0.8rem;
      border-radius: 0.65rem;
    }
    .suggestion-generate-btn:disabled {
      opacity: 0.6;
      cursor: not-allowed;
    }
    .suggestion-summary {
      margin-top: 0.5rem;
      font-size: 0.75rem;
      color: #1f2937;
    }

    /* Dashboard */
    .dashboard { display: flex; flex-direction: column; gap: 1.5rem; }
    .date-range {
      background: white;
      border-radius: 1rem;
      box-shadow: 0 1px 3px rgba(0,0,0,0.05);
      border: 1px solid #f3f4f6;
      padding: 1.25rem;
    }
    .date-range-inner {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 1rem;
    }
    .date-range-label {
      font-size: 0.875rem;
      font-weight: 600;
      color: #374151;
    }
    .date-range-inputs {
      display: flex;
      align-items: center;
      gap: 0.75rem;
    }
    .date-input {
      padding: 0.5rem 1rem;
      background: #f9fafb;
      border: none;
      border-radius: 0.75rem;
      font-size: 0.875rem;
      outline: none;
    }
    .date-input:focus {
      box-shadow: 0 0 0 2px #6366f1;
    }
    .date-separator {
      color: #9ca3af;
    }
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 1rem;
    }
    @media (min-width: 768px) {
      .stats-grid { grid-template-columns: repeat(4, 1fr); }
    }
    .stat-card {
      background: white;
      border-radius: 1rem;
      box-shadow: 0 1px 3px rgba(0,0,0,0.05);
      border: 1px solid #f3f4f6;
      padding: 1.25rem;
      transition: all 0.2s;
    }
    .stat-card:hover {
      box-shadow: 0 10px 15px -3px rgba(0,0,0,0.08);
    }
    .stat-label {
      font-size: 0.875rem;
      color: #6b7280;
      margin-bottom: 0.25rem;
    }
    .stat-value {
      font-size: 2rem;
      font-weight: 800;
      display: flex;
      align-items: baseline;
      gap: 0.5rem;
    }
    .stat-icon {
      font-size: 1.5rem;
    }
    .contribution-card {
      background: white;
      border-radius: 1rem;
      box-shadow: 0 1px 3px rgba(0,0,0,0.05);
      border: 1px solid #f3f4f6;
      padding: 1.5rem;
    }
    .card-title {
      font-size: 1.125rem;
      font-weight: 700;
      color: #111827;
      margin-bottom: 1.25rem;
    }
    .person-section {
      border-left: 4px solid transparent;
    }
    .person-section.david {
      border-left-color: #3b82f6;
    }
    .person-section.sammy {
      border-left-color: #ec4899;
    }
    .person-section-header {
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 1rem;
      margin-bottom: 1rem;
    }
    .person-section-header .card-title {
      margin-bottom: 0;
    }
    .person-section-meta {
      font-size: 0.875rem;
      color: #6b7280;
      font-weight: 600;
    }
    .stat-card.david {
      border-left: 4px solid #3b82f6;
    }
    .stat-card.sammy {
      border-left: 4px solid #ec4899;
    }
    .collapsible-card {
      padding: 0;
      overflow: hidden;
    }
    .collapsible-header {
      width: 100%;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 1rem;
      border: none;
      background: transparent;
      padding: 1.25rem 1.5rem;
      text-align: left;
      cursor: pointer;
    }
    .collapsible-header:hover {
      background: #f9fafb;
    }
    .collapsible-title {
      font-size: 1.125rem;
      font-weight: 700;
      color: #111827;
    }
    .collapsible-subtitle {
      font-size: 0.875rem;
      color: #6b7280;
      margin-top: 0.25rem;
      font-weight: 600;
    }
    .collapsible-caret {
      width: 2rem;
      height: 2rem;
      border-radius: 9999px;
      border: 1px solid #e5e7eb;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.25rem;
      font-weight: 700;
      color: #6b7280;
      background: #f9fafb;
      flex-shrink: 0;
    }
    .collapsible-body {
      padding: 0 1.5rem 1.5rem;
    }
    .collapsible-title-row {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
    }
    .person-badge {
      width: 1.6rem;
      height: 1.6rem;
      border-radius: 0.6rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: #eef2ff;
      color: #4338ca;
      box-shadow: 0 8px 14px -12px rgba(79, 70, 229, 0.6), inset 0 0 0 1px rgba(99, 102, 241, 0.2);
      flex-shrink: 0;
    }
    .person-badge svg {
      width: 0.9rem;
      height: 0.9rem;
    }
    .person-badge.david {
      background: #eff6ff;
      color: #2563eb;
      box-shadow: 0 8px 14px -12px rgba(37, 99, 235, 0.6), inset 0 0 0 1px rgba(59, 130, 246, 0.2);
    }
    .person-badge.sammy {
      background: #fdf2f8;
      color: #db2777;
      box-shadow: 0 8px 14px -12px rgba(219, 39, 119, 0.6), inset 0 0 0 1px rgba(236, 72, 153, 0.2);
    }
    .section-block + .section-block {
      margin-top: 1.5rem;
    }
    .section-title {
      font-size: 0.95rem;
      font-weight: 700;
      color: #111827;
      margin-bottom: 0.75rem;
    }
    .daily-chart {
      background: linear-gradient(135deg, rgba(59, 130, 246, 0.08), rgba(236, 72, 153, 0.08));
      border-radius: 1rem;
      border: 1px solid #e5e7eb;
      padding: 1.25rem;
      position: relative;
      overflow: hidden;
      cursor: crosshair;
    }
    .daily-chart-canvas {
      position: relative;
      width: 100%;
      height: 200px;
    }
    .daily-chart svg {
      width: 100%;
      height: 100%;
    }
    .daily-chart-grid line {
      stroke: rgba(148, 163, 184, 0.35);
      stroke-dasharray: 4 4;
      stroke-width: 0.6;
    }
    .daily-axis-line {
      stroke: rgba(148, 163, 184, 0.6);
      stroke-width: 0.8;
    }
    .daily-axis-y text {
      fill: #94a3b8;
      font-size: 3.2px;
      font-weight: 600;
    }
    .daily-line {
      fill: none;
      stroke-width: 0.6;
      stroke-linecap: round;
      stroke-linejoin: round;
    }
    .daily-line.david { filter: drop-shadow(0 2px 3px rgba(59, 130, 246, 0.28)); }
    .daily-line.sammy { filter: drop-shadow(0 2px 3px rgba(236, 72, 153, 0.28)); }
    .daily-area {
      opacity: 0.35;
    }
    .daily-dot {
      stroke: #ffffff;
      stroke-width: 0.8;
    }
    .daily-hover-line {
      stroke: rgba(15, 23, 42, 0.25);
      stroke-width: 0.7;
      stroke-dasharray: 2 3;
    }
    .daily-hover-dot {
      stroke: #ffffff;
      stroke-width: 1;
    }
    .daily-hover-dot.david { fill: #3b82f6; }
    .daily-hover-dot.sammy { fill: #ec4899; }
    .daily-hover-tooltip {
      position: absolute;
      pointer-events: none;
      padding: 0.45rem 0.6rem;
      border-radius: 0.65rem;
      background: rgba(15, 23, 42, 0.92);
      color: #f8fafc;
      font-size: 0.7rem;
      font-weight: 600;
      box-shadow: 0 10px 18px -12px rgba(15, 23, 42, 0.6);
      transform: translate(-50%, -110%);
      min-width: 7rem;
    }
    .daily-hover-date {
      font-size: 0.65rem;
      color: #cbd5f5;
      letter-spacing: 0.04em;
      text-transform: uppercase;
      margin-bottom: 0.25rem;
    }
    .daily-hover-row {
      display: flex;
      align-items: center;
      gap: 0.4rem;
    }
    .daily-hover-row + .daily-hover-row {
      margin-top: 0.2rem;
    }
    .daily-hover-swatch {
      width: 0.45rem;
      height: 0.45rem;
      border-radius: 999px;
      display: inline-block;
    }
    .daily-hover-swatch.david { background: #3b82f6; }
    .daily-hover-swatch.sammy { background: #ec4899; }
    .daily-dot.david { fill: #3b82f6; }
    .daily-dot.sammy { fill: #ec4899; }
    .daily-axis {
      display: flex;
      justify-content: space-between;
      margin-top: 0.75rem;
      font-size: 0.75rem;
      color: #6b7280;
    }
    .contribution-grid {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 1.25rem;
    }
    .person-card {
      border-radius: 1rem;
      padding: 1.5rem;
      text-align: center;
    }
    .person-card.david { background: #eff6ff; }
    .person-card.sammy { background: #fdf2f8; }
    .person-name {
      font-size: 1.125rem;
      font-weight: 700;
      margin-bottom: 0.5rem;
    }
    .person-card.david .person-name { color: #1e40af; }
    .person-card.sammy .person-name { color: #9d174d; }
    .person-stars {
      font-size: 3rem;
      font-weight: 900;
    }
    .person-card.david .person-stars { color: #3b82f6; }
    .person-card.sammy .person-stars { color: #ec4899; }
    .person-tasks {
      font-size: 0.875rem;
      margin-top: 0.25rem;
    }
    .person-card.david .person-tasks { color: #1e40af; }
    .person-card.sammy .person-tasks { color: #9d174d; }
    .weekly-chart { display: flex; flex-direction: column; gap: 1rem; }
    .week-row {
      display: flex;
      align-items: center;
      gap: 1rem;
    }
    .week-label {
      width: 5rem;
      font-size: 0.875rem;
      font-weight: 500;
      color: #6b7280;
      flex-shrink: 0;
    }
    .week-bar-container {
      flex: 1;
      height: 2.5rem;
      background: #f3f4f6;
      border-radius: 9999px;
      overflow: hidden;
      display: flex;
    }
    .week-bar-david {
      height: 100%;
      background: linear-gradient(90deg, #3b82f6, #6366f1);
      transition: width 0.7s ease;
    }
    .week-bar-sammy {
      height: 100%;
      background: linear-gradient(90deg, #ec4899, #f43f5e);
      transition: width 0.7s ease;
    }
    .week-total {
      width: 4rem;
      text-align: right;
      font-weight: 700;
      color: #fbbf24;
    }
    .chart-legend {
      display: flex;
      justify-content: center;
      gap: 2rem;
      margin-top: 1.5rem;
      padding-top: 1rem;
      border-top: 1px solid #f3f4f6;
    }
    .legend-item {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .legend-color {
      width: 1rem;
      height: 1rem;
      border-radius: 50%;
    }
    .legend-color.david { background: linear-gradient(135deg, #3b82f6, #6366f1); }
    .legend-color.sammy { background: linear-gradient(135deg, #ec4899, #f43f5e); }
    .legend-label {
      font-size: 0.875rem;
      color: #6b7280;
    }
    .category-grid {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 1rem;
    }
    @media (min-width: 768px) {
      .category-grid { grid-template-columns: repeat(3, 1fr); }
    }
    .category-stat {
      padding: 1rem;
      border-radius: 0.75rem;
      background: #f9fafb;
      border-left: 4px solid var(--cat-color);
    }
    .category-stat-header {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .category-stat-name {
      font-size: 0.875rem;
      font-weight: 600;
      color: #374151;
    }
    .category-stat-value {
      display: flex;
      align-items: baseline;
      gap: 0.25rem;
      margin-top: 0.25rem;
    }
    .category-stat-stars {
      font-size: 1.5rem;
      font-weight: 800;
      color: #111827;
    }
    .category-stat-star-icon {
      color: #fbbf24;
    }
    .category-stat-count {
      font-size: 0.75rem;
      color: #6b7280;
      margin-left: 0.25rem;
    }
    .achievements-header {
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 1rem;
      margin-bottom: 1rem;
    }
    .achievements-header .card-title {
      margin-bottom: 0;
    }
    .achievements-count {
      font-size: 0.875rem;
      font-weight: 600;
      color: #6b7280;
    }
    .achievements-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
      gap: 0.9rem;
    }
    .achievement-card {
      border: 1px solid #e5e7eb;
      border-radius: 0.9rem;
      background: linear-gradient(135deg, #ffffff, #f8fafc);
      padding: 0.85rem;
      display: flex;
      gap: 0.85rem;
      align-items: flex-start;
      min-height: 5rem;
      box-shadow: 0 12px 26px -20px rgba(15, 23, 42, 0.45);
      transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .achievement-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 18px 32px -22px rgba(15, 23, 42, 0.45);
    }
    .achievement-card.earned {
      background: linear-gradient(135deg, #ecfdf5, #d1fae5);
      border-color: #86efac;
    }
    .achievement-icon {
      font-size: 0.9rem;
      width: 2.3rem;
      height: 2.3rem;
      border-radius: 0.75rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      font-weight: 700;
      color: #4338ca;
      background: linear-gradient(135deg, #eef2ff, #e0e7ff);
      box-shadow: inset 0 0 0 1px rgba(99, 102, 241, 0.2);
    }
    .achievement-card.earned .achievement-icon {
      background: linear-gradient(135deg, #34d399, #10b981);
      color: #ffffff;
      box-shadow: 0 10px 18px -12px rgba(16, 185, 129, 0.6);
    }
    .achievement-title {
      font-size: 0.9rem;
      font-weight: 700;
      color: #111827;
    }
    .achievement-desc {
      font-size: 0.75rem;
      color: #6b7280;
      margin-top: 0.125rem;
    }
    .achievement-progress {
      font-size: 0.7rem;
      font-weight: 700;
      letter-spacing: 0.03em;
      color: #047857;
      margin-top: 0.25rem;
    }
    .achievement-card:not(.earned) .achievement-progress {
      color: #64748b;
    }

    /* Toast */
    .toast {
      position: fixed;
      bottom: 1.5rem;
      left: 50%;
      transform: translateX(-50%);
      background: #1f2937;
      color: white;
      padding: 1rem 1.25rem;
      border-radius: 1rem;
      box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
      display: flex;
      align-items: center;
      gap: 1rem;
      z-index: 50;
    }
    .toast-message {
      font-weight: 500;
    }
    .toast-undo {
      padding: 0.375rem 1rem;
      background: rgba(255,255,255,0.2);
      border: none;
      border-radius: 0.5rem;
      color: white;
      font-weight: 600;
      font-size: 0.875rem;
      cursor: pointer;
      transition: all 0.15s;
    }
    .toast-undo:hover {
      background: rgba(255,255,255,0.3);
    }

    /* Completion popup */
    .completion-popup {
      position: fixed;
      left: 50%;
      top: 28%;
      transform: translateX(-50%);
      background: white;
      color: #111827;
      padding: 0.75rem 1rem;
      border-radius: 1rem;
      border: 1px solid #e5e7eb;
      box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
      z-index: 60;
      text-align: center;
      min-width: 13rem;
      animation: completion-pop 0.3s ease-out;
    }
    .completion-popup.low { background: #f9fafb; }
    .completion-popup.mid { background: #ecfeff; border-color: #38bdf8; }
    .completion-popup.high {
      background: linear-gradient(135deg, #fef3c7, #fde68a);
      border-color: #f59e0b;
      padding: 1.1rem 1.6rem;
      min-width: 16rem;
      animation: completion-pop 0.3s ease-out, completion-glow 1.5s ease-in-out infinite;
    }
    .completion-title {
      font-weight: 700;
      font-size: 1rem;
    }
    .completion-task {
      margin-top: 0.25rem;
      font-size: 0.875rem;
      color: #374151;
      word-break: break-word;
    }
    .completion-meta {
      margin-top: 0.5rem;
      font-size: 0.7rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: #6b7280;
    }
    .streak-popup {
      position: fixed;
      left: 50%;
      top: 12%;
      transform: translateX(-50%);
      background: linear-gradient(135deg, #fef3c7, #fde68a);
      color: #7c2d12;
      padding: 1.5rem 2.1rem;
      border-radius: 1.25rem;
      border: 1px solid #f59e0b;
      box-shadow: 0 35px 65px -20px rgba(245, 158, 11, 0.7);
      z-index: 65;
      text-align: center;
      min-width: 22rem;
      animation: streak-pop 0.35s ease-out, streak-popup-glow 2.2s ease-in-out infinite;
    }
    .streak-popup.david {
      background: linear-gradient(135deg, #dbeafe, #bfdbfe);
      border-color: #60a5fa;
      color: #1e3a8a;
    }
    .streak-popup.sammy {
      background: linear-gradient(135deg, #fce7f3, #fbcfe8);
      border-color: #f472b6;
      color: #9d174d;
    }
    .streak-popup-title {
      font-size: 1.05rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.08em;
    }
    .streak-popup-count {
      margin-top: 0.35rem;
      font-size: 2rem;
      font-weight: 800;
    }
    .streak-popup-meta {
      margin-top: 0.35rem;
      font-size: 0.75rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: inherit;
      opacity: 0.8;
    }
    .fireworks-canvas {
      position: fixed;
      inset: 0;
      z-index: 55;
      pointer-events: none;
    }

    /* Streak badge */
    .streak-badge {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      margin-left: 0.5rem;
      padding: 0.15rem 0.45rem;
      border-radius: 999px;
      font-size: 0.75rem;
      font-weight: 700;
      background: #e5e7eb;
      color: #374151;
      transform-origin: left center;
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .streak-badge.zero {
      background: #f3f4f6;
      color: #9ca3af;
    }
    .streak-badge.level-1 {
      background: #dcfce7;
      color: #166534;
    }
    .streak-badge.level-2 {
      background: #cffafe;
      color: #0e7490;
      box-shadow: 0 0 0 2px rgba(14, 116, 144, 0.15);
    }
    .streak-badge.level-3 {
      background: linear-gradient(135deg, #fde68a, #fca5a5);
      color: #7c2d12;
      box-shadow: 0 6px 18px -8px rgba(249, 115, 22, 0.7);
    }
    .streak-badge.level-4 {
      background: linear-gradient(135deg, #fef3c7, #f59e0b);
      color: #7c2d12;
      box-shadow: 0 10px 22px -8px rgba(245, 158, 11, 0.75);
      animation: streak-glow 1.8s ease-in-out infinite;
    }
    @keyframes streak-glow {
      0%, 100% { transform: scale(1); filter: drop-shadow(0 0 0 rgba(245, 158, 11, 0.4)); }
      50% { transform: scale(1.08); filter: drop-shadow(0 0 12px rgba(245, 158, 11, 0.75)); }
    }

    /* Streaks */
    .streaks-panel {
      display: flex;
      flex-wrap: wrap;
      gap: 0.75rem;
    }
    .streak-mini {
      display: flex;
      align-items: center;
      gap: 0.4rem;
      padding: 0.4rem 0.75rem;
      border-radius: 999px;
      border: none;
      background: #f9fafb;
      font-size: 0.75rem;
      font-weight: 600;
      color: #374151;
    }
    .streak-mini-name {
      font-size: 0.75rem;
      color: #374151;
    }
    .streak-mini-icon {
      width: 0.55rem;
      height: 0.55rem;
      border-radius: 999px;
      background: linear-gradient(135deg, #fbbf24, #f97316);
      box-shadow: 0 0 0 2px rgba(251, 191, 36, 0.25);
      flex-shrink: 0;
    }
    .streak-mini-count {
      font-size: 0.85rem;
      font-weight: 700;
      color: #111827;
    }
    .streak-mini-unit {
      font-size: 0.7rem;
      color: #6b7280;
    }
    .streak-mini.david .streak-mini-icon {
      background: linear-gradient(135deg, #60a5fa, #2563eb);
      box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2);
    }
    .streak-mini.sammy .streak-mini-icon {
      background: linear-gradient(135deg, #f9a8d4, #db2777);
      box-shadow: 0 0 0 2px rgba(219, 39, 119, 0.2);
    }

    /* Reminders */
    .reminder-banner {
      background: #fff1f2;
      border: 1px solid #fecdd3;
      color: #9f1239;
      padding: 0.75rem 1rem;
      border-radius: 1rem;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
    }
    .reminder-text {
      font-weight: 600;
    }
    .reminder-meta {
      font-size: 0.75rem;
      color: #be123c;
    }

    /* Age badge */
    .badge-age {
      background: #f3f4f6;
      color: #6b7280;
    }
    .badge-age.stale {
      background: #fee2e2;
      color: #b91c1c;
    }
    .task-card.stale {
      border-color: #fca5a5;
      box-shadow: 0 0 0 2px rgba(248, 113, 113, 0.2);
      animation: pulse 2s ease-in-out infinite;
    }

    /* Mobile adjustments */
    @media (max-width: 640px) {
      .new-task-btn span { display: none; }
      .new-task-btn { padding: 0.625rem; }
      .header-inner { padding: 0 1rem; }
      .header-top { flex-direction: column; align-items: flex-start; gap: 0.75rem; height: auto; padding: 0.5rem 0; }
      .header-actions {
        width: 100%;
        display: grid;
        grid-template-columns: 1fr auto;
        grid-template-areas:
          "view view"
          "user actions";
        gap: 0.5rem;
        align-items: center;
      }
      .view-toggle {
        grid-area: view;
        width: 100%;
        justify-content: space-between;
      }
      .user-toggle { grid-area: user; }
      .user-switch { width: auto; }
      .header-action-group {
        grid-area: actions;
        justify-content: flex-end;
      }
      .tabs { -webkit-overflow-scrolling: touch; scroll-snap-type: x proximity; }
      .tab { scroll-snap-align: start; }
      .main { padding: 1rem; }
      .form-row { grid-template-columns: 1fr; }
      .user-label { display: none; }
      .filters-header { align-items: flex-start; flex-direction: column; }
      .filters-body { grid-template-columns: 1fr; }
      .filters-toggle { width: 100%; text-align: left; }
      .filter-clear { width: 100%; }
      .filter-input,
      .filter-select,
      .option-pill,
      .option-select { min-height: 2.5rem; }
      .quick-add-options.expanded { max-height: 32rem; }
      .category-suggestion,
      .owner-suggestion,
      .ai-suggestion { flex-wrap: wrap; }
      .category-suggestion button,
      .owner-suggestion button,
      .ai-suggestion-btn { width: 100%; text-align: center; }
      .relationship-section { grid-template-columns: 1fr; }
      .modal { max-width: 100%; }
      .modal-header { padding: 1rem; }
      .modal-body { padding: 1rem; }
      .form-actions { flex-direction: column; }
      .task-card-inner { padding: 0.875rem; gap: 0.75rem; }
      .task-check { width: 2.25rem; height: 2.25rem; }
      .quick-assign { opacity: 1; transform: none; }
      .task-actions { opacity: 1; }
      .quick-assign-btn { width: 2.25rem; height: 2.25rem; }
      .task-action { padding: 0.625rem; }
      .task-meta { gap: 0.5rem; }
      .completion-hint { display: none; }
      .achievements-header { align-items: flex-start; flex-direction: column; }
      .streaks-panel { gap: 0.5rem; }
      .streak-mini-unit { display: none; }
      .board-column-header { padding-left: 0; padding-right: 0; }
      .reminder-banner { flex-direction: column; align-items: flex-start; }
      .completion-popup { width: calc(100% - 2rem); }
      .streak-popup { width: calc(100% - 2rem); min-width: 0; }
    }
    @media (max-width: 480px) {
      .view-toggle { width: 100%; }
      .quick-add-main { flex-wrap: wrap; }
      .quick-add-submit { width: 100%; justify-content: center; }
    }
  </style>
</head>
<body>
  <div id="root"></div>

  <script type="text/babel">
    const { useState, useEffect, useMemo, useRef, useLayoutEffect } = React;

    // Storage utilities (server-backed JSON)
    const API_BASE = window.location.pathname || 'index.php';
    const apiUrl = (action) => `${API_BASE}?action=${encodeURIComponent(action)}`;

    const loadFromServer = async () => {
      const response = await fetch(apiUrl('load'), { cache: 'no-store' });
      if (!response.ok) {
        throw new Error(`Load failed: ${response.status}`);
      }
      return response.json();
    };

    const saveToServer = async (payload) => {
      const response = await fetch(apiUrl('save'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      if (!response.ok) {
        throw new Error(`Save failed: ${response.status}`);
      }
    };

    // Categories with icons
    const DEFAULT_CATEGORIES = [
      { id: 'home', name: 'Home', color: '#10B981', bg: '#ECFDF5', icon: '🏠' },
      { id: 'admin', name: 'Admin', color: '#6366F1', bg: '#EEF2FF', icon: '📋' },
      { id: 'shopping', name: 'Shopping', color: '#F59E0B', bg: '#FFFBEB', icon: '🛒' },
      { id: 'work', name: 'Work', color: '#3B82F6', bg: '#EFF6FF', icon: '💼' },
      { id: 'learning', name: 'Learning', color: '#14B8A6', bg: '#ECFEFF', icon: '📚' },
      { id: 'maintenance', name: 'Maintenance', color: '#F97316', bg: '#FFF7ED', icon: '🔧' },
      { id: 'travel', name: 'Travel', color: '#0EA5E9', bg: '#E0F2FE', icon: '✈️' },
      { id: 'family', name: 'Family', color: '#E11D48', bg: '#FFF1F2', icon: '🎁' },
      { id: 'health', name: 'Health', color: '#EC4899', bg: '#FDF2F8', icon: '❤️' },
      { id: 'finance', name: 'Finance', color: '#8B5CF6', bg: '#F5F3FF', icon: '💰' }
    ];
    const normalizeCategory = (category) => {
      if (!category || typeof category !== 'object') return null;
      const id = typeof category.id === 'string' ? category.id : '';
      if (!id) return null;
      const name = typeof category.name === 'string' ? category.name : id;
      const color = typeof category.color === 'string' ? category.color : '#6366F1';
      const bg = typeof category.bg === 'string' ? category.bg : `${color}20`;
      const icon = typeof category.icon === 'string' ? category.icon : '';
      return { ...category, id, name, color, bg, icon };
    };
    const mergeCategories = (storedCategories) => {
      const normalized = Array.isArray(storedCategories)
        ? storedCategories.map(normalizeCategory).filter(Boolean)
        : [];
      const merged = [];
      const seen = new Set();
      normalized.forEach((category) => {
        if (seen.has(category.id)) return;
        merged.push(category);
        seen.add(category.id);
      });
      DEFAULT_CATEGORIES.forEach((category) => {
        if (seen.has(category.id)) return;
        merged.push(category);
        seen.add(category.id);
      });
      return merged;
    };
    const PRIORITY_MAX = 5;
    const STALE_HIGH_PRIORITY_DAYS = 7;
    const DEFAULT_STREAKS = {
      david: { current: 0, longest: 0, lastDate: null },
      sammy: { current: 0, longest: 0, lastDate: null }
    };

    // Category prediction rules
    const DEFAULT_CATEGORY_RULES = {
      home: {
        strong: ['laundry', 'dishes', 'vacuum', 'mop', 'clean', 'tidy', 'declutter', 'organize', 'dust', 'wipe', 'kitchen', 'bathroom', 'bedroom', 'garage'],
        medium: ['garden', 'lawn', 'mow', 'plants', 'water plants', 'bins', 'trash', 'recycle', 'house', 'room', 'furniture', 'sheets']
      },
      admin: {
        strong: ['appointment', 'renew', 'application', 'paperwork', 'document', 'claim', 'policy', 'insurance', 'council', 'hmrc', 'gov', 'passport', 'license'],
        medium: ['email', 'call', 'phone', 'schedule', 'book', 'register', 'form', 'cancel', 'update', 'submit', 'apply', 'letter', 'reference']
      },
      shopping: {
        strong: ['grocery', 'groceries', 'supermarket', 'order', 'delivery', 'buy', 'purchase', 'shop', 'pick up', 'collect', 'basket', 'amazon', 'tesco', 'sainsbury', 'aldi', 'lidl'],
        medium: ['store', 'market', 'gift', 'returns', 'refund']
      },
      work: {
        strong: ['meeting', 'project', 'deadline', 'client', 'report', 'presentation', 'proposal', 'review', 'standup', 'roadmap', 'stakeholder', 'jira', 'ticket', 'bug', 'feature'],
        medium: ['office', 'zoom', 'teams', 'slack', 'deploy', 'release', 'estimate', 'docs', 'brief']
      },
      learning: {
        strong: ['study', 'learn', 'course', 'training', 'lesson', 'homework', 'assignment', 'exam', 'revision', 'lecture', 'seminar', 'workshop', 'certification'],
        medium: ['reading', 'practice', 'flashcards', 'notes', 'tutorial']
      },
      maintenance: {
        strong: ['repair', 'fix', 'service', 'maintenance', 'boiler', 'plumber', 'electrician', 'hvac', 'leak', 'broken', 'replace', 'install'],
        medium: ['paint', 'car', 'mot', 'tyre', 'oil', 'engine', 'garage', 'spares']
      },
      travel: {
        strong: ['flight', 'train', 'hotel', 'airbnb', 'booking', 'ticket', 'itinerary', 'trip', 'travel', 'journey'],
        medium: ['check-in', 'boarding', 'luggage', 'visa', 'car hire', 'rental']
      },
      family: {
        strong: ['birthday', 'anniversary', 'family', 'parents', 'mum', 'dad', 'kids', 'school run', 'playdate', 'grandparents', 'wedding'],
        medium: ['visit', 'dinner', 'party', 'celebration']
      },
      health: {
        strong: ['doctor', 'dentist', 'gp', 'clinic', 'therapy', 'gym', 'workout', 'exercise', 'run', 'walk', 'yoga', 'meditate', 'physio', 'prescription', 'medicine'],
        medium: ['pharmacy', 'vaccination', 'diet', 'sleep', 'mental health']
      },
      finance: {
        strong: ['pay', 'bill', 'invoice', 'tax', 'bank', 'transfer', 'budget', 'salary', 'rent', 'mortgage', 'expense', 'receipt', 'refund'],
        medium: ['pension', 'savings', 'invest', 'accountant', 'statement']
      }
    };

    const DEFAULT_OWNER_KEYWORDS = {
      david: ['@david', 'david', 'dav', 'dave'],
      sammy: ['@sammy', 'sammy', 'sam']
    };

    const OWNER_IDS = ['david', 'sammy'];
    const MIN_CATEGORY_SCORE = 3;
    const MIN_OWNER_SCORE = 3;
    const CATEGORY_CONFLICT_MARGIN = 2;
    const MIN_SUGGESTION_TOKEN_LENGTH = 4;
    const HISTORY_SUGGESTION_LIMITS = { strong: 3, medium: 4, light: 5, owner: 10 };
    const STOP_WORDS = new Set([
      'about', 'above', 'after', 'again', 'among', 'around', 'before', 'below',
      'between', 'could', 'every', 'first', 'found', 'from', 'have', 'here',
      'into', 'just', 'more', 'most', 'other', 'over', 'some', 'such', 'than',
      'that', 'their', 'them', 'then', 'there', 'these', 'they', 'this', 'those',
      'through', 'today', 'under', 'until', 'upon', 'were', 'what', 'when',
      'where', 'which', 'while', 'with', 'within', 'without', 'would', 'your',
      'task', 'tasks', 'todo', 'note', 'notes', 'check', 'review', 'update',
      'plan', 'done', 'doing', 'need', 'make', 'made', 'misc'
    ]);

    const normalizeRuleList = (value) => {
      const rawList = Array.isArray(value)
        ? value
        : typeof value === 'string'
          ? value.split(/,|\n/)
          : [];
      const seen = new Set();
      const result = [];
      rawList.forEach((term) => {
        const cleaned = String(term || '').trim().toLowerCase();
        if (!cleaned) return;
        if (seen.has(cleaned)) return;
        seen.add(cleaned);
        result.push(cleaned);
      });
      return result;
    };

    const normalizeCategoryRules = (input, categories, fallback = DEFAULT_CATEGORY_RULES) => {
      const source = input && typeof input === 'object' ? input : fallback;
      const list = Array.isArray(categories) ? categories : [];
      return list.reduce((acc, category) => {
        const fallbackRules = fallback?.[category.id] || {};
        const rules = source?.[category.id] || fallbackRules || {};
        acc[category.id] = {
          strong: normalizeRuleList(rules.strong),
          medium: normalizeRuleList(rules.medium),
          light: normalizeRuleList(rules.light)
        };
        return acc;
      }, {});
    };

    const normalizeOwnerKeywords = (input, fallback = DEFAULT_OWNER_KEYWORDS) => {
      const source = input && typeof input === 'object' ? input : fallback;
      return OWNER_IDS.reduce((acc, owner) => {
        const keywords = source?.[owner] || fallback?.[owner] || [];
        acc[owner] = normalizeRuleList(keywords);
        return acc;
      }, {});
    };

    const formatRuleList = (list) => (Array.isArray(list) ? list.join(', ') : '');

    const buildCategoryRuleText = (rules, categories) => {
      const list = Array.isArray(categories) ? categories : [];
      return list.reduce((acc, category) => {
        const current = rules?.[category.id] || {};
        acc[category.id] = {
          strong: formatRuleList(current.strong),
          medium: formatRuleList(current.medium),
          light: formatRuleList(current.light)
        };
        return acc;
      }, {});
    };

    const buildOwnerKeywordText = (ownerKeywords) => (
      OWNER_IDS.reduce((acc, owner) => {
        acc[owner] = formatRuleList(ownerKeywords?.[owner]);
        return acc;
      }, {})
    );

    const parseCategoryRuleText = (textByCategory, categories) => {
      const list = Array.isArray(categories) ? categories : [];
      return list.reduce((acc, category) => {
        const entry = textByCategory?.[category.id] || {};
        acc[category.id] = {
          strong: normalizeRuleList(entry.strong),
          medium: normalizeRuleList(entry.medium),
          light: normalizeRuleList(entry.light)
        };
        return acc;
      }, {});
    };

    const parseOwnerKeywordText = (textByOwner) => (
      OWNER_IDS.reduce((acc, owner) => {
        acc[owner] = normalizeRuleList(textByOwner?.[owner]);
        return acc;
      }, {})
    );

    const mergeKeywordList = (text, additions) => {
      const existing = normalizeRuleList(text);
      if (!Array.isArray(additions) || additions.length === 0) return text || '';
      const seen = new Set(existing);
      const merged = [...existing];
      additions.forEach((token) => {
        const cleaned = String(token || '').trim().toLowerCase();
        if (!cleaned || seen.has(cleaned)) return;
        seen.add(cleaned);
        merged.push(cleaned);
      });
      if (merged.length === existing.length) return text || '';
      return formatRuleList(merged);
    };

    const countCategoryRuleTerms = (rules, categories) => {
      const list = Array.isArray(categories) ? categories : [];
      return list.reduce((total, category) => {
        const entry = rules?.[category.id] || {};
        return total
          + (entry.strong?.length || 0)
          + (entry.medium?.length || 0)
          + (entry.light?.length || 0);
      }, 0);
    };

    const countOwnerRuleTerms = (rules) => (
      OWNER_IDS.reduce((total, owner) => total + (rules?.[owner]?.length || 0), 0)
    );

    const escapeRegExp = (value) => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

    const containsTerm = (text, term) => {
      if (!text || !term) return false;
      if (term.includes(' ') || /[^a-z0-9]/.test(term)) {
        return text.includes(term);
      }
      return new RegExp(`\\b${escapeRegExp(term)}\\b`).test(text);
    };

    const scoreTerms = (text, terms, weight) => {
      if (!Array.isArray(terms) || terms.length === 0) return 0;
      return terms.reduce((score, term) => {
        if (containsTerm(text, term)) {
          const lengthBoost = Math.min(3, Math.floor(term.length / 4));
          return score + weight + lengthBoost;
        }
        return score;
      }, 0);
    };

    const scoreCategory = (text, categoryId, rules = DEFAULT_CATEGORY_RULES) => {
      const source = rules && typeof rules === 'object' ? rules : DEFAULT_CATEGORY_RULES;
      const ruleSet = source?.[categoryId];
      if (!ruleSet) return 0;
      return scoreTerms(text, ruleSet.strong, 4)
        + scoreTerms(text, ruleSet.medium, 2)
        + scoreTerms(text, ruleSet.light, 1);
    };

    // Predict category from title/description
    const predictCategory = (title, categories, description = '', rules = DEFAULT_CATEGORY_RULES) => {
      const text = [title, description].filter(Boolean).join(' ').toLowerCase().trim();
      if (!text) return null;

      let bestMatch = null;
      let bestScore = 0;
      let secondScore = 0;

      categories.forEach((category) => {
        const nameScore = containsTerm(text, category.name.toLowerCase()) ? MIN_CATEGORY_SCORE : 0;
        const score = scoreCategory(text, category.id, rules) + nameScore;
        if (score > bestScore) {
          secondScore = bestScore;
          bestScore = score;
          bestMatch = category;
        } else if (score > secondScore) {
          secondScore = score;
        }
      });

      if (bestScore < MIN_CATEGORY_SCORE) return null;
      if (secondScore >= MIN_CATEGORY_SCORE && (bestScore - secondScore) <= CATEGORY_CONFLICT_MARGIN) return null;
      return bestMatch;
    };

    const tokenize = (text) => (
      (text || '')
        .toLowerCase()
        .match(/[a-z0-9]+/g)
      || []
    );

    const buildSuggestionBlocklist = (base, additions) => {
      const blocklist = new Set(base);
      (Array.isArray(additions) ? additions : []).forEach((token) => {
        if (!token) return;
        blocklist.add(String(token).trim().toLowerCase());
      });
      return blocklist;
    };

    const buildBaseSuggestionBlocklist = (categories) => {
      const blocklist = new Set(STOP_WORDS);
      OWNER_IDS.forEach((owner) => blocklist.add(owner));
      (Array.isArray(categories) ? categories : []).forEach((category) => {
        if (!category) return;
        tokenize(category.name || '').forEach((token) => blocklist.add(token));
        if (category.id) blocklist.add(String(category.id).toLowerCase());
      });
      return blocklist;
    };

    const getSuggestionTokens = (task, blocklist) => {
      const text = [task?.title, task?.description].filter(Boolean).join(' ');
      if (!text) return [];
      const unique = new Set();
      tokenize(text).forEach((token) => {
        if (token.length < MIN_SUGGESTION_TOKEN_LENGTH) return;
        if (/^\d+$/.test(token)) return;
        if (blocklist && blocklist.has(token)) return;
        unique.add(token);
      });
      return Array.from(unique);
    };

    const getMinSuggestionTokenCount = (totalTasks) => {
      if (totalTasks >= 12) return 3;
      if (totalTasks >= 6) return 2;
      return 1;
    };

    const buildSuggestionStats = (tasks, groupIds, groupKey, blockedByGroup) => {
      const totals = {};
      const tokenCountsByGroup = {};
      const totalTokenCounts = {};
      (Array.isArray(groupIds) ? groupIds : []).forEach((groupId) => {
        totals[groupId] = 0;
        tokenCountsByGroup[groupId] = {};
      });

      (Array.isArray(tasks) ? tasks : []).forEach((task) => {
        const groupId = groupKey(task);
        if (!groupId || !tokenCountsByGroup[groupId]) return;
        const tokens = getSuggestionTokens(task, blockedByGroup?.[groupId]);
        if (!tokens.length) return;
        totals[groupId] += 1;
        tokens.forEach((token) => {
          tokenCountsByGroup[groupId][token] = (tokenCountsByGroup[groupId][token] || 0) + 1;
          totalTokenCounts[token] = (totalTokenCounts[token] || 0) + 1;
        });
      });

      return { totals, tokenCountsByGroup, totalTokenCounts };
    };

    const rankSuggestionTokens = (tokenCounts, totalTokenCounts, groupTotal) => {
      const minCount = getMinSuggestionTokenCount(groupTotal);
      return Object.entries(tokenCounts || {})
        .filter(([, count]) => count >= minCount)
        .map(([token, count]) => {
          const total = totalTokenCounts?.[token] || count;
          const coverage = groupTotal ? count / groupTotal : 0;
          const specificity = total ? count / total : 0;
          const score = (coverage * 0.65 + specificity * 0.35) * count;
          return { token, count, score };
        })
        .sort((a, b) => b.score - a.score || b.count - a.count || a.token.localeCompare(b.token));
    };

    const buildHistoryKeywordSuggestions = (tasks, categories, existingCategoryRules, existingOwnerKeywords) => {
      const categoryList = Array.isArray(categories) ? categories : [];
      const categoryIds = categoryList.map((category) => category.id).filter(Boolean);
      const baseBlocklist = buildBaseSuggestionBlocklist(categoryList);
      const categoryBlocklists = categoryIds.reduce((acc, categoryId) => {
        const current = existingCategoryRules?.[categoryId] || {};
        const existingTerms = [
          ...(current.strong || []),
          ...(current.medium || []),
          ...(current.light || [])
        ];
        acc[categoryId] = buildSuggestionBlocklist(baseBlocklist, existingTerms);
        return acc;
      }, {});
      const ownerBlocklists = OWNER_IDS.reduce((acc, owner) => {
        acc[owner] = buildSuggestionBlocklist(baseBlocklist, existingOwnerKeywords?.[owner] || []);
        return acc;
      }, {});

      const categoryStats = buildSuggestionStats(tasks, categoryIds, (task) => task?.category, categoryBlocklists);
      const ownerStats = buildSuggestionStats(tasks, OWNER_IDS, (task) => task?.assignedTo, ownerBlocklists);

      const categorySuggestions = {};
      categoryIds.forEach((categoryId) => {
        const entries = rankSuggestionTokens(
          categoryStats.tokenCountsByGroup[categoryId],
          categoryStats.totalTokenCounts,
          categoryStats.totals[categoryId]
        );
        const tokens = entries.map((entry) => entry.token);
        categorySuggestions[categoryId] = {
          strong: tokens.slice(0, HISTORY_SUGGESTION_LIMITS.strong),
          medium: tokens.slice(
            HISTORY_SUGGESTION_LIMITS.strong,
            HISTORY_SUGGESTION_LIMITS.strong + HISTORY_SUGGESTION_LIMITS.medium
          ),
          light: tokens.slice(
            HISTORY_SUGGESTION_LIMITS.strong + HISTORY_SUGGESTION_LIMITS.medium,
            HISTORY_SUGGESTION_LIMITS.strong + HISTORY_SUGGESTION_LIMITS.medium + HISTORY_SUGGESTION_LIMITS.light
          )
        };
      });

      const ownerSuggestions = {};
      OWNER_IDS.forEach((owner) => {
        const entries = rankSuggestionTokens(
          ownerStats.tokenCountsByGroup[owner],
          ownerStats.totalTokenCounts,
          ownerStats.totals[owner]
        );
        ownerSuggestions[owner] = entries.slice(0, HISTORY_SUGGESTION_LIMITS.owner).map((entry) => entry.token);
      });

      return { categorySuggestions, ownerSuggestions };
    };

    const buildOwnerModel = (tasks) => {
      const model = { categoryScores: {}, tokenScores: {}, totalByOwner: {} };
      OWNER_IDS.forEach((owner) => { model.totalByOwner[owner] = 0; });

      (Array.isArray(tasks) ? tasks : []).forEach((task) => {
        const owner = task?.assignedTo;
        if (!OWNER_IDS.includes(owner)) return;
        model.totalByOwner[owner] += 1;

        if (task?.category) {
          if (!model.categoryScores[task.category]) model.categoryScores[task.category] = {};
          model.categoryScores[task.category][owner] = (model.categoryScores[task.category][owner] || 0) + 3;
        }

        tokenize(task?.title).forEach((token) => {
          if (token.length < 4) return;
          if (!model.tokenScores[token]) model.tokenScores[token] = {};
          model.tokenScores[token][owner] = (model.tokenScores[token][owner] || 0) + 1;
        });
      });

      return model;
    };

    // Predict owner suggestion from title + history
    const predictOwner = (title, categoryId, model, description = '', ownerKeywords = DEFAULT_OWNER_KEYWORDS) => {
      const text = [title, description].filter(Boolean).join(' ').toLowerCase().trim();
      if (!text) return null;

      const scores = { david: 0, sammy: 0 };
      const keywordSource = ownerKeywords && typeof ownerKeywords === 'object'
        ? ownerKeywords
        : DEFAULT_OWNER_KEYWORDS;
      Object.entries(keywordSource).forEach(([owner, terms]) => {
        scores[owner] += scoreTerms(text, terms, 6);
      });

      if (categoryId && model?.categoryScores?.[categoryId]) {
        OWNER_IDS.forEach((owner) => {
          scores[owner] += model.categoryScores[categoryId][owner] || 0;
        });
      }

      tokenize(text).forEach((token) => {
        const tokenScores = model?.tokenScores?.[token];
        if (!tokenScores) return;
        OWNER_IDS.forEach((owner) => {
          scores[owner] += (tokenScores[owner] || 0) * 0.5;
        });
      });

      const [best, second] = OWNER_IDS.slice().sort((a, b) => scores[b] - scores[a]);
      if (scores[best] < MIN_OWNER_SCORE) return null;
      if ((scores[best] - scores[second]) < 1.5) return null;
      return best;
    };

    const generateId = () => `task_${Date.now()}_${Math.random().toString(36).substr(2, 9)}`;

    const formatDate = (dateStr) => {
      if (!dateStr) return null;
      const date = new Date(dateStr);
      const today = new Date();
      const tomorrow = new Date(today);
      tomorrow.setDate(tomorrow.getDate() + 1);
      if (date.toDateString() === today.toDateString()) return 'Today';
      if (date.toDateString() === tomorrow.toDateString()) return 'Tomorrow';
      return date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
    };

    const isOverdue = (dateStr) => {
      if (!dateStr) return false;
      const date = new Date(dateStr);
      const today = new Date();
      today.setHours(0, 0, 0, 0);
      return date < today;
    };

    const normalizeStreaks = (input) => {
      const base = { ...DEFAULT_STREAKS };
      if (!input || typeof input !== 'object') return base;
      Object.keys(base).forEach((user) => {
        const data = input[user] || {};
        const current = Number.isFinite(data.current) ? Math.max(0, data.current) : 0;
        const longest = Number.isFinite(data.longest) ? Math.max(0, data.longest) : 0;
        const lastDate = typeof data.lastDate === 'string' ? data.lastDate : null;
        base[user] = { current, longest: Math.max(current, longest), lastDate };
      });
      return base;
    };

    const getDateKey = (date) => {
      const target = date instanceof Date ? date : new Date(date || Date.now());
      if (Number.isNaN(target.getTime())) {
        return new Date().toISOString().split('T')[0];
      }
      return target.toISOString().split('T')[0];
    };

    const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    const normalizeRecurring = (recurring) => {
      if (!recurring) return null;
      if (recurring === true) return { type: 'daily' };
      if (recurring === false) return null;
      if (typeof recurring === 'string') {
        const type = recurring.toLowerCase();
        if (['daily', 'weekly', 'monthly', 'specific-day'].includes(type)) {
          return { type };
        }
        return null;
      }
      if (typeof recurring !== 'object') return null;

      const type = typeof recurring.type === 'string' ? recurring.type : '';
      if (!['daily', 'weekly', 'monthly', 'specific-day'].includes(type)) return null;

      const dayOfWeek = Number.isInteger(recurring.dayOfWeek)
        ? Math.min(6, Math.max(0, recurring.dayOfWeek))
        : null;
      const dayOfMonth = Number.isInteger(recurring.dayOfMonth)
        ? Math.min(31, Math.max(1, recurring.dayOfMonth))
        : null;

      return {
        type,
        ...(dayOfWeek != null ? { dayOfWeek } : {}),
        ...(dayOfMonth != null ? { dayOfMonth } : {})
      };
    };

    const buildRecurringConfig = (type, dayOfWeek) => {
      if (!type) return null;
      if (type === 'specific-day') {
        const safeDay = Number.isInteger(dayOfWeek) ? Math.min(6, Math.max(0, dayOfWeek)) : new Date().getDay();
        return { type, dayOfWeek: safeDay };
      }
      return { type };
    };

    const getRecurringLabel = (recurring) => {
      const data = normalizeRecurring(recurring);
      if (!data) return '';
      if (data.type === 'daily') return 'Daily';
      if (data.type === 'weekly') return 'Weekly';
      if (data.type === 'monthly') return 'Monthly';
      if (data.type === 'specific-day') {
        const dayLabel = Number.isInteger(data.dayOfWeek) ? WEEKDAYS[data.dayOfWeek] : 'specific day';
        return `Every ${dayLabel}`;
      }
      return '';
    };

    const addDays = (base, amount) => {
      const next = new Date(base.getTime());
      next.setDate(next.getDate() + amount);
      return next;
    };

    const startOfDay = (date) => new Date(date.getFullYear(), date.getMonth(), date.getDate());

    const getNextWeekday = (base, targetDay) => {
      const next = startOfDay(base);
      const current = next.getDay();
      let delta = (targetDay - current + 7) % 7;
      if (delta === 0) delta = 7;
      next.setDate(next.getDate() + delta);
      return next;
    };

    const getNextMonthlyDate = (base, dayOfMonth) => {
      const year = base.getFullYear();
      const month = base.getMonth() + 1;
      const maxDay = new Date(year, month + 1, 0).getDate();
      const safeDay = Math.min(Math.max(1, dayOfMonth), maxDay);
      return new Date(year, month, safeDay);
    };

    const getNextRecurringDate = (task) => {
      const recurring = normalizeRecurring(task?.recurring);
      if (!recurring) return null;
      if (!task?.completedAt) return null;
      const completedAt = new Date(task.completedAt);
      if (Number.isNaN(completedAt.getTime())) return null;

      const baseDate = startOfDay(completedAt);
      const dueDate = task?.dueDate ? new Date(task.dueDate) : null;
      const dueDateValid = dueDate && !Number.isNaN(dueDate.getTime());
      const dayOfWeek = Number.isInteger(recurring.dayOfWeek)
        ? recurring.dayOfWeek
        : (dueDateValid ? dueDate.getDay() : baseDate.getDay());
      const dayOfMonth = Number.isInteger(recurring.dayOfMonth)
        ? recurring.dayOfMonth
        : (dueDateValid ? dueDate.getDate() : baseDate.getDate());

      switch (recurring.type) {
        case 'daily':
          return addDays(baseDate, 1);
        case 'weekly':
          return addDays(baseDate, 7);
        case 'monthly':
          return getNextMonthlyDate(baseDate, dayOfMonth);
        case 'specific-day':
          return getNextWeekday(baseDate, dayOfWeek);
        default:
          return null;
      }
    };

    const getDaysSince = (dateStr) => {
      if (!dateStr) return 0;
      const date = new Date(dateStr);
      if (Number.isNaN(date.getTime())) return 0;
      const start = new Date(date.getFullYear(), date.getMonth(), date.getDate());
      const today = new Date();
      const todayStart = new Date(today.getFullYear(), today.getMonth(), today.getDate());
      const diff = todayStart - start;
      if (diff <= 0) return 0;
      return Math.floor(diff / (24 * 60 * 60 * 1000));
    };

    const getTaskAgeLabel = (days) => (days === 0 ? 'Today' : `${days}d`);

    const updatePriorityStreaks = (prevStreaks, user, dateKey) => {
      const next = normalizeStreaks(prevStreaks);
      if (!next[user]) return next;
      const streak = next[user];
      if (streak.lastDate === dateKey) return next;
      const yesterday = new Date(dateKey);
      if (Number.isNaN(yesterday.getTime())) return next;
      yesterday.setDate(yesterday.getDate() - 1);
      const yesterdayKey = getDateKey(yesterday);
      const current = streak.lastDate === yesterdayKey ? streak.current + 1 : 1;
      const longest = Math.max(streak.longest, current);
      next[user] = { current, longest, lastDate: dateKey };
      return next;
    };

    const decayStreaks = (prevStreaks, referenceDate = new Date()) => {
      const prevNormalized = normalizeStreaks(prevStreaks);
      const next = { ...prevNormalized };
      const todayKey = getDateKey(referenceDate);
      const yesterday = new Date(referenceDate);
      yesterday.setDate(yesterday.getDate() - 1);
      const yesterdayKey = getDateKey(yesterday);

      Object.keys(next).forEach((user) => {
        const streak = next[user];
        const isCurrent = streak.lastDate === todayKey || streak.lastDate === yesterdayKey;
        if (!isCurrent && streak.current !== 0) {
          next[user] = { ...streak, current: 0 };
        }
      });

      const unchanged = Object.keys(next).every((user) => {
        const prev = prevNormalized[user];
        const cur = next[user];
        return prev.current === cur.current && prev.longest === cur.longest && prev.lastDate === cur.lastDate;
      });
      return unchanged ? prevStreaks : next;
    };

    const getStreakLevel = (current) => {
      if (current <= 0) return 'zero';
      if (current < 3) return 'level-1';
      if (current < 6) return 'level-2';
      if (current < 10) return 'level-3';
      return 'level-4';
    };

    const getStreakScale = (current) => {
      if (current <= 0) return 1;
      return 1 + Math.min(0.55, current * 0.03);
    };

    const normalizeTask = (task) => {
      if (!task || typeof task !== 'object') return null;
      const recurring = normalizeRecurring(task.recurring);
      const recurrenceId = typeof task.recurrenceId === 'string'
        ? task.recurrenceId
        : (recurring ? task.id : null);
      return {
        ...task,
        recurring,
        recurrenceId,
        link: typeof task.link === 'string' ? task.link.trim() : '',
        createdBy: typeof task.createdBy === 'string' ? task.createdBy : 'unknown',
        editHistory: Array.isArray(task.editHistory) ? task.editHistory : [],
        dependsOn: Array.isArray(task.dependsOn) ? task.dependsOn : [],
        linkedTo: Array.isArray(task.linkedTo) ? task.linkedTo : []
      };
    };

    const normalizeTaskList = (list) => (
      Array.isArray(list) ? list.map(normalizeTask).filter(Boolean) : []
    );

    const getLinkHref = (link) => {
      if (!link || typeof link !== 'string') return '';
      const trimmed = link.trim();
      if (!trimmed) return '';
      if (/^https?:\/\//i.test(trimmed)) return trimmed;
      return `https://${trimmed}`;
    };

    const getTaskPriorityValue = (task) => (
      Number.isFinite(task?.priority) ? task.priority : 0
    );

    const getTaskCreatedTime = (task) => {
      const createdAt = task?.createdAt ? new Date(task.createdAt) : null;
      return createdAt && !Number.isNaN(createdAt.getTime()) ? createdAt.getTime() : 0;
    };

    const compareTasksByPriorityAndDate = (a, b) => {
      const priorityDiff = getTaskPriorityValue(b) - getTaskPriorityValue(a);
      if (priorityDiff !== 0) return priorityDiff;
      const createdDiff = getTaskCreatedTime(a) - getTaskCreatedTime(b);
      if (createdDiff !== 0) return createdDiff;
      return (a?.title || '').localeCompare(b?.title || '');
    };

    const sortTasksByPriorityAndDate = (list) => (
      Array.isArray(list) ? [...list].sort(compareTasksByPriorityAndDate) : []
    );

    const arraysEqual = (left, right) => {
      if (!Array.isArray(left) || !Array.isArray(right)) return false;
      if (left.length !== right.length) return false;
      for (let i = 0; i < left.length; i += 1) {
        if (left[i] !== right[i]) return false;
      }
      return true;
    };

    const applyTaskUpdate = (task, updates, editor, action = 'edit') => {
      const changedFields = Object.keys(updates).filter((key) => {
        const previous = task[key];
        const next = updates[key];
        if (Array.isArray(previous) && Array.isArray(next)) {
          return !arraysEqual(previous, next);
        }
        return previous !== next;
      });
      if (changedFields.length === 0) return task;
      const editHistory = Array.isArray(task.editHistory) ? task.editHistory : [];
      const entry = { at: new Date().toISOString(), by: editor, action, fields: changedFields };
      return { ...task, ...updates, editHistory: [...editHistory, entry] };
    };

    // Tooltip component
    const Tooltip = ({ children, text, position = 'top' }) => {
      const [isVisible, setIsVisible] = useState(false);
      const [isMobile, setIsMobile] = useState(() => {
        if (typeof window === 'undefined' || !window.matchMedia) return false;
        return window.matchMedia('(max-width: 640px)').matches;
      });
      const [coords, setCoords] = useState({ top: 0, left: 0, transform: 'translate(-50%, -100%)' });
      const triggerRef = useRef(null);
      const tooltipRef = useRef(null);

      const updatePosition = () => {
        const trigger = triggerRef.current;
        if (!trigger) return;
        const rect = trigger.getBoundingClientRect();

        if (position === 'right') {
          setCoords({
            top: rect.top + rect.height / 2,
            left: rect.right + 8,
            transform: 'translate(0, -50%)'
          });
        } else {
          setCoords({
            top: rect.top - 8,
            left: rect.left + rect.width / 2,
            transform: 'translate(-50%, -100%)'
          });
        }
      };

      useEffect(() => {
        if (!isVisible || isMobile) return;
        updatePosition();

        const handleUpdate = () => updatePosition();
        window.addEventListener('scroll', handleUpdate, true);
        window.addEventListener('resize', handleUpdate);
        return () => {
          window.removeEventListener('scroll', handleUpdate, true);
          window.removeEventListener('resize', handleUpdate);
        };
      }, [isVisible, position, isMobile]);

      useLayoutEffect(() => {
        if (!isVisible || isMobile) return;
        const tooltip = tooltipRef.current;
        if (!tooltip) return;
        const rect = tooltip.getBoundingClientRect();
        const padding = 8;
        let deltaX = 0;
        let deltaY = 0;

        if (rect.left < padding) deltaX = padding - rect.left;
        if (rect.right > window.innerWidth - padding) deltaX = (window.innerWidth - padding) - rect.right;
        if (rect.top < padding) deltaY = padding - rect.top;
        if (rect.bottom > window.innerHeight - padding) deltaY = (window.innerHeight - padding) - rect.bottom;

        if (deltaX || deltaY) {
          setCoords((prev) => ({
            ...prev,
            left: prev.left + deltaX,
            top: prev.top + deltaY
          }));
        }
      }, [isVisible, coords.left, coords.top, isMobile]);

      useEffect(() => {
        if (typeof window === 'undefined' || !window.matchMedia) return undefined;
        const media = window.matchMedia('(max-width: 640px)');
        const handleChange = (event) => setIsMobile(event.matches);
        if (media.addEventListener) {
          media.addEventListener('change', handleChange);
        } else {
          media.addListener(handleChange);
        }
        return () => {
          if (media.removeEventListener) {
            media.removeEventListener('change', handleChange);
          } else {
            media.removeListener(handleChange);
          }
        };
      }, []);

      if (isMobile || !text) return <div className="tooltip-container">{children}</div>;

      return (
        <div
          className="tooltip-container"
          ref={triggerRef}
          onMouseEnter={() => setIsVisible(true)}
          onMouseLeave={() => setIsVisible(false)}
          onFocus={() => setIsVisible(true)}
          onBlur={() => setIsVisible(false)}
        >
          {children}
          {isVisible && ReactDOM.createPortal(
            <span
              ref={tooltipRef}
              className={`tooltip ${position === 'right' ? 'tooltip-right' : ''} tooltip-visible`}
              style={{ top: coords.top, left: coords.left, transform: coords.transform }}
            >
              {text}
            </span>,
            document.body
          )}
        </div>
      );
    };

    // Icons
    const CheckIcon = () => (
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round">
        <polyline points="20 6 9 17 4 12" />
      </svg>
    );

    const PlusIcon = () => (
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round">
        <line x1="12" y1="5" x2="12" y2="19" /><line x1="5" y1="12" x2="19" y2="12" />
      </svg>
    );

    const XIcon = () => (
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <line x1="18" y1="6" x2="6" y2="18" /><line x1="6" y1="6" x2="18" y2="18" />
      </svg>
    );

    const TagIcon = () => (
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <path d="M12 2H2v10l9.29 9.29c.94.94 2.48.94 3.42 0l6.58-6.58c.94-.94.94-2.48 0-3.42L12 2Z" /><path d="M7 7h.01" />
      </svg>
    );

    const SparklesIcon = () => (
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <path d="M12 3l1.5 4.5L18 9l-4.5 1.5L12 15l-1.5-4.5L6 9l4.5-1.5L12 3z" />
        <path d="M19 13l1 3 3 1-3 1-1 3-1-3-3-1 3-1 1-3z" />
      </svg>
    );

    const EditIcon = () => (
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" /><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z" />
      </svg>
    );

    const TrashIcon = () => (
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <polyline points="3 6 5 6 21 6" /><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
      </svg>
    );

    const UndoIcon = () => (
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <polyline points="1 4 1 10 7 10" /><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10" />
      </svg>
    );

    const CalendarIcon = () => (
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <rect x="3" y="4" width="18" height="18" rx="2" /><line x1="16" y1="2" x2="16" y2="6" /><line x1="8" y1="2" x2="8" y2="6" /><line x1="3" y1="10" x2="21" y2="10" />
      </svg>
    );

    const RepeatIcon = () => (
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <polyline points="17 1 21 5 17 9" /><path d="M3 11V9a4 4 0 0 1 4-4h14" /><polyline points="7 23 3 19 7 15" /><path d="M21 13v2a4 4 0 0 1-4 4H3" />
      </svg>
    );

    const WarningIcon = () => (
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" /><line x1="12" y1="9" x2="12" y2="13" /><line x1="12" y1="17" x2="12.01" y2="17" />
      </svg>
    );

    const ClockIcon = () => (
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <circle cx="12" cy="12" r="10" />
        <path d="M12 6v6l4 2" />
      </svg>
    );

    const DependencyIcon = () => (
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <path d="M12 2l8 4-8 4-8-4 8-4z" />
        <path d="M4 10l8 4 8-4" />
        <path d="M4 14l8 4 8-4" />
      </svg>
    );

    const LinkIcon = () => (
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <path d="M10 13a5 5 0 0 0 7.07 0l3.54-3.54a5 5 0 0 0-7.07-7.07L11 4" />
        <path d="M14 11a5 5 0 0 0-7.07 0L3.4 14.54a5 5 0 0 0 7.07 7.07L13 20" />
      </svg>
    );

    // Star component
    const Star = ({ filled, size = 16 }) => (
      <svg width={size} height={size} viewBox="0 0 24 24" fill={filled ? "currentColor" : "none"} stroke="currentColor" strokeWidth="2">
        <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2" />
      </svg>
    );

    // Star Rating
    const StarRating = ({ rating, onChange, readonly = false, size = 16 }) => {
      const [hovered, setHovered] = useState(0);
      const starLabels = ['Low priority', 'Below average', 'Normal priority', 'High priority', 'Urgent'];
      
      return (
        <Tooltip text={starLabels[rating - 1] || 'Set priority'}>
          <div className="stars" onMouseLeave={() => setHovered(0)}>
            {[1, 2, 3, 4, 5].map((star) => (
              <span
                key={star}
                onClick={() => !readonly && onChange?.(star)}
                onMouseEnter={() => !readonly && setHovered(star)}
                className={`star ${star <= (hovered || rating) ? 'filled' : ''} ${readonly ? 'readonly' : ''}`}
              >
                <Star filled={star <= (hovered || rating)} size={size} />
              </span>
            ))}
          </div>
        </Tooltip>
      );
    };

    // Mini stars for top tasks
    const MiniStars = ({ count }) => (
      <div className="top-task-priority">
        {Array.from({ length: count }, (_, i) => (
          <Star key={i} filled size={10} />
        ))}
      </div>
    );

    // Confetti
    const ConfettiBurst = ({ active, onComplete, level = 3 }) => {
      const isMax = level >= PRIORITY_MAX;
      const particleCount = isMax ? 50 : Math.min(22, 6 + level * 3);
      const distance = isMax ? 60 : 18 + level * 3.5;
      const duration = isMax ? 900 : 300 + level * 40;

      useEffect(() => {
        if (active) {
          const timer = setTimeout(onComplete, duration);
          return () => clearTimeout(timer);
        }
      }, [active, onComplete, duration]);

      if (!active) return null;

      const particles = Array.from({ length: particleCount }, (_, i) => ({
        id: i,
        angle: (i * (360 / particleCount)) * (Math.PI / 180),
        color: ['#10B981', '#6366F1', '#F59E0B', '#EC4899', '#3B82F6'][i % 5]
      }));

      return (
        <div className="confetti-container">
          {particles.map(p => (
            <div
              key={p.id}
              className="confetti-particle animate-confetti"
              style={{
                backgroundColor: p.color,
                '--tx': `${Math.cos(p.angle) * distance}px`,
                '--ty': `${Math.sin(p.angle) * distance}px`,
              }}
            />
          ))}
        </div>
      );
    };

    // Top Tasks Preview Component
    const TopTasksPreview = ({ tasks, categories, onNavigate }) => {
      const davidTasks = sortTasksByPriorityAndDate(
        tasks.filter(t => t.assignedTo === 'david')
      ).slice(0, 3);
      
      const sammyTasks = sortTasksByPriorityAndDate(
        tasks.filter(t => t.assignedTo === 'sammy')
      ).slice(0, 3);

      const renderTaskList = (taskList, person) => {
        if (taskList.length === 0) {
          return <div className="top-tasks-empty">No tasks assigned</div>;
        }
        return (
          <div className="top-tasks-list">
            {taskList.map(task => {
              const category = categories.find(c => c.id === task.category);
              return (
                <Tooltip key={task.id} text={`Priority ${task.priority}/5${category ? ` • ${category.name}` : ''}`}>
                  <div className="top-task-item" onClick={() => onNavigate(person)}>
                    <MiniStars count={task.priority} />
                    {category && <span className="top-task-icon">{category.icon}</span>}
                    <span className="top-task-title">{task.title}</span>
                  </div>
                </Tooltip>
              );
            })}
          </div>
        );
      };

      return (
        <div className="top-tasks-section">
          <div className="top-tasks-card">
            <div className="top-tasks-header david">
              <span>👨‍💻</span>
              <span>David's Top Priorities</span>
            </div>
            {renderTaskList(davidTasks, 'david')}
          </div>
          <div className="top-tasks-card">
            <div className="top-tasks-header sammy">
              <span>👩‍💻</span>
              <span>Sammy's Top Priorities</span>
            </div>
            {renderTaskList(sammyTasks, 'sammy')}
          </div>
        </div>
      );
    };

    // Quick Add Bar
    const QuickAddBar = ({ onAdd, categories, ownerModel, categoryRules, ownerKeywords, defaultAssignedTo = 'unallocated' }) => {
      const [title, setTitle] = useState('');
      const [isExpanded, setIsExpanded] = useState(false);
      const [priority, setPriority] = useState(3);
      const [category, setCategory] = useState('');
      const [assignedTo, setAssignedTo] = useState(defaultAssignedTo || 'unallocated');
      const [suggestedCategory, setSuggestedCategory] = useState(null);
      const [suggestedOwner, setSuggestedOwner] = useState(null);
      const [recurringType, setRecurringType] = useState('');
      const [recurringDay, setRecurringDay] = useState(new Date().getDay());
      const inputRef = useRef(null);

      useEffect(() => {
        setAssignedTo(defaultAssignedTo || 'unallocated');
      }, [defaultAssignedTo]);
      useEffect(() => {
        inputRef.current?.focus();
      }, []);

      // Predict category when title changes
      useEffect(() => {
        if (title.length > 2 && !category) {
          const predicted = predictCategory(title, categories, '', categoryRules);
          setSuggestedCategory(predicted);
        } else {
          setSuggestedCategory(null);
        }
      }, [title, category, categories, categoryRules]);

      // Predict owner when title changes
      useEffect(() => {
        if (title.length > 2) {
          const suggestedCategoryId = category || suggestedCategory?.id;
          const predictedOwner = predictOwner(title, suggestedCategoryId, ownerModel, '', ownerKeywords);
          if (predictedOwner && predictedOwner !== assignedTo) {
            setSuggestedOwner(predictedOwner);
            return;
          }
        }
        setSuggestedOwner(null);
      }, [title, category, suggestedCategory, assignedTo, ownerModel, ownerKeywords]);

      const handleSubmit = () => {
        if (!title.trim()) return;
        const recurring = buildRecurringConfig(recurringType, recurringDay);
        onAdd({
          id: generateId(),
          title: title.trim(),
          description: '',
          priority,
          category,
          dueDate: '',
          assignedTo,
          link: '',
          recurring,
          createdAt: new Date().toISOString(),
          dependsOn: [],
          linkedTo: []
        });
        setTitle('');
        setPriority(3);
        setCategory('');
        setAssignedTo(defaultAssignedTo || 'unallocated');
        setRecurringType('');
        setRecurringDay(new Date().getDay());
        setIsExpanded(false);
        setSuggestedCategory(null);
        setSuggestedOwner(null);
      };

      const handleKeyDown = (e) => {
        if (e.key === 'Enter' && !e.shiftKey) handleSubmit();
        if (e.key === 'Escape') { setIsExpanded(false); setTitle(''); }
      };

      const acceptSuggestion = () => {
        if (suggestedCategory) {
          setCategory(suggestedCategory.id);
          setSuggestedCategory(null);
        }
      };

      const acceptOwnerSuggestion = () => {
        if (suggestedOwner) {
          setAssignedTo(suggestedOwner);
          setSuggestedOwner(null);
        }
      };

      return (
        <div className="quick-add">
          <div className="quick-add-main">
            <Tooltip text="Add a new task">
              <div className="quick-add-icon"><PlusIcon /></div>
            </Tooltip>
            <input
              type="text"
              ref={inputRef}
              value={title}
              onChange={(e) => setTitle(e.target.value)}
              onFocus={() => setIsExpanded(true)}
              onKeyDown={handleKeyDown}
              placeholder="Add a new task..."
              className="quick-add-input"
              autoFocus
            />
            {title && (
              <Tooltip text="Press Enter to add">
                <button onClick={handleSubmit} className="quick-add-submit">Add</button>
              </Tooltip>
            )}
          </div>
          <div className={`quick-add-options ${isExpanded && title ? 'expanded' : ''}`}>
            <div className="option-group">
              <span className="option-label">Priority</span>
              <StarRating rating={priority} onChange={setPriority} size={14} />
            </div>
            <div className="option-group">
              <span className="option-label">Assign</span>
              <div className="option-pills">
                {['unallocated', 'david', 'sammy'].map(person => (
                  <Tooltip key={person} text={person === 'unallocated' ? 'Leave unassigned' : `Assign to ${person}`}>
                    <button
                      onClick={() => setAssignedTo(person)}
                      className={`option-pill ${assignedTo === person ? 'active' : ''}`}
                    >
                      {person === 'unallocated' ? 'Unassigned' : person.charAt(0).toUpperCase() + person.slice(1)}
                    </button>
                  </Tooltip>
                ))}
              </div>
            </div>
            <div className="option-group">
              <span className="option-label">Category</span>
              <select value={category} onChange={(e) => { setCategory(e.target.value); setSuggestedCategory(null); }} className="option-select">
                <option value="">None</option>
                {categories.map(cat => <option key={cat.id} value={cat.id}>{cat.icon} {cat.name}</option>)}
              </select>
            </div>
            <div className="option-group">
              <span className="option-label">Repeat</span>
              <select
                value={recurringType}
                onChange={(e) => {
                  const nextType = e.target.value;
                  setRecurringType(nextType);
                  if (nextType !== 'specific-day') {
                    setRecurringDay(new Date().getDay());
                  }
                }}
                className="option-select"
              >
                <option value="">None</option>
                <option value="daily">Daily</option>
                <option value="weekly">Weekly</option>
                <option value="monthly">Monthly</option>
                <option value="specific-day">Specific day</option>
              </select>
            </div>
            {recurringType === 'specific-day' && (
              <div className="option-group">
                <span className="option-label">Day</span>
                <select
                  value={recurringDay}
                  onChange={(e) => setRecurringDay(Number(e.target.value))}
                  className="option-select"
                >
                  {WEEKDAYS.map((day, index) => (
                    <option key={day} value={index}>{day}</option>
                  ))}
                </select>
              </div>
            )}

            {suggestedCategory && !category && (
              <div className="category-suggestion">
                <span>Suggested: {suggestedCategory.icon} {suggestedCategory.name}</span>
                <button onClick={acceptSuggestion}>Apply</button>
              </div>
            )}
            {suggestedOwner && (
              <div className="owner-suggestion">
                <span>Suggested owner: {suggestedOwner.charAt(0).toUpperCase() + suggestedOwner.slice(1)}</span>
                <button onClick={acceptOwnerSuggestion}>Assign</button>
              </div>
            )}
          </div>
        </div>
      );
    };

    // Task Filters
    const TaskFilters = ({
      categories,
      searchTerm,
      categoryFilter,
      priorityFilter,
      startDateFilter,
      completedDateFilter,
      onSearchChange,
      onCategoryChange,
      onPriorityChange,
      onStartDateChange,
      onCompletedDateChange,
      onClear,
      totalCount,
      filteredCount
    }) => {
      const hasFilters = Boolean(
        searchTerm.trim() ||
        categoryFilter ||
        priorityFilter ||
        startDateFilter ||
        completedDateFilter
      );
      const [isCollapsed, setIsCollapsed] = useState(true);
      return (
        <div className={`filters ${isCollapsed ? 'collapsed' : ''}`}>
          <div className="filters-header">
            <div className="filters-title">
              <span>Search & Filters</span>
              <span className="filters-meta">Showing {filteredCount} of {totalCount} tasks</span>
              {hasFilters && <span className="filters-status">Active</span>}
            </div>
            <button
              type="button"
              className="filters-toggle"
              onClick={() => setIsCollapsed(prev => !prev)}
              aria-expanded={!isCollapsed}
            >
              {isCollapsed ? 'Show filters' : 'Hide filters'}
            </button>
          </div>
          <div className="filters-body">
            <div className="filter-group">
              <span className="filter-label">Search</span>
              <input
                type="text"
                value={searchTerm}
                onChange={(e) => onSearchChange(e.target.value)}
                className="filter-input"
                placeholder="Search tasks..."
              />
            </div>
            <div className="filter-group">
              <span className="filter-label">Category</span>
              <select value={categoryFilter} onChange={(e) => onCategoryChange(e.target.value)} className="filter-select">
                <option value="">All</option>
                <option value="__none">No category</option>
                {categories.map(cat => <option key={cat.id} value={cat.id}>{cat.name}</option>)}
              </select>
            </div>
            <div className="filter-group">
              <span className="filter-label">Priority</span>
              <select value={priorityFilter} onChange={(e) => onPriorityChange(e.target.value)} className="filter-select">
                <option value="">All</option>
                {[1, 2, 3, 4, 5].map(level => (
                  <option key={level} value={String(level)}>{level}</option>
                ))}
              </select>
            </div>
            <div className="filter-group">
              <span className="filter-label">Started on/after</span>
              <input
                type="date"
                value={startDateFilter}
                onChange={(e) => onStartDateChange(e.target.value)}
                className="filter-input"
              />
            </div>
            <div className="filter-group">
              <span className="filter-label">Completed on/before</span>
              <input
                type="date"
                value={completedDateFilter}
                onChange={(e) => onCompletedDateChange(e.target.value)}
                className="filter-input"
              />
            </div>
            <button type="button" className="filter-clear" onClick={onClear} disabled={!hasFilters}>Clear</button>
          </div>
        </div>
      );
    };

    // Task Card
    const TaskCard = ({ task, categories, onComplete, onAssign, onEdit, onDelete, viewMode, onDragStart, onDragEnd, isDragging, taskLookup }) => {
      const [showConfetti, setShowConfetti] = useState(false);
      const [isCompleting, setIsCompleting] = useState(false);
      const category = categories.find(c => c.id === task.category);
      const isCompact = viewMode === 'summary';
      const isUnassigned = task.assignedTo === 'unallocated';
      const dependencyIds = Array.isArray(task.dependsOn) ? task.dependsOn : [];
      const linkIds = Array.isArray(task.linkedTo) ? task.linkedTo : [];
      const ageDays = getDaysSince(task.createdAt);
      const ageLabel = task.createdAt ? getTaskAgeLabel(ageDays) : 'Unknown';
      const isStaleHighPriority = task.priority === PRIORITY_MAX && ageDays >= STALE_HIGH_PRIORITY_DAYS;
      const recurringLabel = getRecurringLabel(task.recurring);
      const linkHref = getLinkHref(task.link);

      const summarizeTasks = (ids) => {
        const titles = ids.map(id => taskLookup?.get(id)?.title || 'Unknown task');
        const visible = titles.slice(0, 3);
        const suffix = titles.length > 3 ? ` +${titles.length - 3} more` : '';
        return { count: titles.length, text: `${visible.join(', ')}${suffix}` };
      };

      const dependencyInfo = summarizeTasks(dependencyIds);
      const linkInfo = summarizeTasks(linkIds);

      const handleComplete = () => {
        if (isUnassigned) return;
        setIsCompleting(true);
        setShowConfetti(true);
        setTimeout(() => onComplete(task.id), 400);
      };

      const handleDragStart = (event) => {
        event.dataTransfer.setData('text/plain', task.id);
        event.dataTransfer.effectAllowed = 'move';
        onDragStart?.(task.id);
      };

      const handleDragEnd = () => {
        onDragEnd?.();
      };

      return (
        <div
          className={`task-card ${isCompleting ? 'completing' : ''} ${category ? 'has-category' : ''} ${isStaleHighPriority ? 'stale' : ''} draggable ${isDragging ? 'dragging' : ''}`}
          style={{ '--category-color': category?.color }}
          draggable
          onDragStart={handleDragStart}
          onDragEnd={handleDragEnd}
        >
          <ConfettiBurst active={showConfetti} onComplete={() => setShowConfetti(false)} level={task.priority} />
          <div className="task-card-inner">
            <Tooltip text={isUnassigned ? 'Assign to David or Sammy to complete' : 'Mark as complete'}>
              <button onClick={handleComplete} className={`task-check ${isUnassigned ? 'disabled' : ''}`}>
                <CheckIcon />
              </button>
            </Tooltip>
            <div className="task-content">
              <div className="task-header">
                <div>
                  <div className="task-title-row">
                    {category && (
                      <Tooltip text={category.name}>
                        <span className="task-category-icon">{category.icon}</span>
                      </Tooltip>
                    )}
                    <h4 className={`task-title ${isCompact ? 'compact' : 'detailed'}`}>{task.title}</h4>
                  </div>
                  {!isCompact && task.description && <p className="task-desc">{task.description}</p>}
                </div>
                <div className="quick-assign">
                  {['unallocated', 'david', 'sammy'].filter(p => p !== task.assignedTo).map(person => (
                    <Tooltip key={person} text={person === 'unallocated' ? 'Move to unassigned' : `Assign to ${person}`}>
                      <button
                        onClick={(e) => { e.stopPropagation(); onAssign(task.id, person); }}
                        className="quick-assign-btn"
                      >
                        {person === 'unallocated' ? 'U' : person.charAt(0).toUpperCase()}
                      </button>
                    </Tooltip>
                  ))}
                </div>
              </div>
              <div className={`task-meta ${isCompact ? 'compact' : ''}`}>
                <StarRating rating={task.priority} readonly size={14} />
                {category && (
                  <Tooltip text={`Category: ${category.name}`}>
                    <span className="badge badge-category" style={{ '--badge-bg': category.bg, '--badge-color': category.color }}>
                      {category.name}
                    </span>
                  </Tooltip>
                )}
                {linkHref && (
                  <Tooltip text="Open link">
                    <a
                      href={linkHref}
                      className="badge badge-link"
                      target="_blank"
                      rel="noreferrer"
                      onClick={(e) => e.stopPropagation()}
                    >
                      <LinkIcon /> Link
                    </a>
                  </Tooltip>
                )}
                {task.dueDate && (
                  <Tooltip text={`Due: ${new Date(task.dueDate).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' })}`}>
                    <span className={`badge badge-date ${isOverdue(task.dueDate) ? 'overdue' : ''}`}>
                      <CalendarIcon /> {formatDate(task.dueDate)}
                    </span>
                  </Tooltip>
                )}
                <Tooltip text={task.createdAt ? `Created ${new Date(task.createdAt).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })}` : 'Created date unknown'}>
                  <span className={`badge badge-age ${isStaleHighPriority ? 'stale' : ''}`}>
                    <ClockIcon /> {ageLabel}
                  </span>
                </Tooltip>
                {recurringLabel && (
                  <Tooltip text={`Repeats ${recurringLabel}`}>
                    <span className="badge badge-recurring"><RepeatIcon /> {recurringLabel}</span>
                  </Tooltip>
                )}
                {dependencyInfo.count > 0 && (
                  <Tooltip text={`Depends on: ${dependencyInfo.text}`}>
                    <span className="badge badge-relationship">
                      <DependencyIcon /> {dependencyInfo.count} deps
                    </span>
                  </Tooltip>
                )}
                {linkInfo.count > 0 && (
                  <Tooltip text={`Linked to: ${linkInfo.text}`}>
                    <span className="badge badge-relationship">
                      <LinkIcon /> {linkInfo.count} links
                    </span>
                  </Tooltip>
                )}
                {isUnassigned && (
                  <Tooltip text="Assign this task to complete it">
                    <span className="unassigned-warning">
                      <WarningIcon /> Needs assignment
                    </span>
                  </Tooltip>
                )}
              </div>
            </div>
            <div className="task-actions">
              <Tooltip text="Edit task">
                <button onClick={() => onEdit(task)} className="task-action"><EditIcon /></button>
              </Tooltip>
              <Tooltip text="Delete task">
                <button onClick={() => onDelete(task.id)} className="task-action delete"><TrashIcon /></button>
              </Tooltip>
            </div>
          </div>
        </div>
      );
    };

    // Task Column
    const TaskColumn = ({
      column,
      tasks,
      categories,
      onComplete,
      onAssign,
      onEdit,
      onDelete,
      viewMode,
      onDropTask,
      draggingTaskId,
      onDragStart,
      onDragEnd,
      taskLookup,
      hasFilters,
      streaks
    }) => {
      const [isDragOver, setIsDragOver] = useState(false);
      const [isCollapsed, setIsCollapsed] = useState(false);

      const handleDragOver = (event) => {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        if (!isDragOver) setIsDragOver(true);
      };

      const handleDragLeave = (event) => {
        if (!event.currentTarget.contains(event.relatedTarget)) {
          setIsDragOver(false);
        }
      };

      const handleDrop = (event) => {
        event.preventDefault();
        const taskId = event.dataTransfer.getData('text/plain');
        if (taskId) onDropTask(taskId, column.id);
        setIsDragOver(false);
      };

      return (
        <div
          className={`board-column ${isDragOver ? 'drag-over' : ''}`}
          onDragOver={handleDragOver}
          onDragLeave={handleDragLeave}
          onDrop={handleDrop}
        >
          <button
            type="button"
            className="board-column-header"
            onClick={() => setIsCollapsed(prev => !prev)}
            aria-expanded={!isCollapsed}
          >
            <div className="board-column-title">
              <span className="board-column-name">{column.label}</span>
              {['david', 'sammy'].includes(column.id) && (
                <StreakBadge streak={streaks?.[column.id]} />
              )}
            </div>
            <div className="board-column-meta">
              <span className="board-column-count">{tasks.length}</span>
              <span className="board-column-caret">{isCollapsed ? '+' : '-'}</span>
            </div>
          </button>
          {!isCollapsed && (
            <div className="board-column-body">
              {tasks.length === 0 ? (
                <div className="board-empty">{hasFilters ? 'No matching tasks' : 'Drop tasks here'}</div>
              ) : (
                tasks.map(task => (
                  <TaskCard
                    key={task.id}
                    task={task}
                    categories={categories}
                    onComplete={onComplete}
                    onAssign={onAssign}
                    onEdit={onEdit}
                    onDelete={onDelete}
                    viewMode={viewMode}
                    onDragStart={onDragStart}
                    onDragEnd={onDragEnd}
                    isDragging={draggingTaskId === task.id}
                    taskLookup={taskLookup}
                  />
                ))
              )}
            </div>
          )}
        </div>
      );
    };

    // Completed Task Card
    const CompletedTaskCard = ({ task, categories, onRestore }) => {
      const category = categories.find(c => c.id === task.category);
      return (
        <div className="completed-card">
          <Tooltip text="Completed!">
            <div className="completed-check"><CheckIcon /></div>
          </Tooltip>
          <div style={{ flex: 1, minWidth: 0 }}>
            <div className="completed-title-row">
              {category && <span>{category.icon}</span>}
              <h4 className="completed-title">{task.title}</h4>
            </div>
            <div className="completed-meta">
              <StarRating rating={task.priority} readonly size={12} />
              {category && <span>{category.name}</span>}
              <span>Completed by {task.assignedTo.charAt(0).toUpperCase() + task.assignedTo.slice(1)}</span>
              <span>{new Date(task.completedAt).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}</span>
            </div>
          </div>
          <Tooltip text="Restore task">
            <button onClick={() => onRestore(task.id)} className="restore-btn"><UndoIcon /></button>
          </Tooltip>
        </div>
      );
    };

    // Empty State
    const EmptyState = ({ type, onAddTask }) => {
      const content = {
        unallocated: { emoji: '📥', title: 'Unassigned column is clear!', subtitle: 'New tasks will land here first' },
        david: { emoji: '👨‍💻', title: "David's list is empty", subtitle: 'Assign tasks from the unassigned column' },
        sammy: { emoji: '👩‍💻', title: "Sammy's list is empty", subtitle: 'Assign tasks from the unassigned column' },
        completed: { emoji: '🎯', title: 'No completed tasks yet', subtitle: 'Get started by checking off some tasks!' }
      };
      const c = content[type] || content.unallocated;
      return (
        <div className="empty-state">
          <div className="empty-emoji">{c.emoji}</div>
          <h3 className="empty-title">{c.title}</h3>
          <p className="empty-subtitle">{c.subtitle}</p>
          {type !== 'completed' && <button onClick={onAddTask} className="empty-btn">Add your first task</button>}
        </div>
      );
    };

    // Task Modal
    const TaskModal = ({ isOpen, onClose, onSave, onDelete, task, categories, allTasks, ownerModel, categoryRules, ownerKeywords }) => {
      const [formData, setFormData] = useState({
        title: '',
        description: '',
        priority: 3,
        category: '',
        dueDate: '',
        assignedTo: 'unallocated',
        link: '',
        recurring: null,
        dependsOn: [],
        linkedTo: []
      });
      const [suggestedCategory, setSuggestedCategory] = useState(null);
      const [suggestedOwner, setSuggestedOwner] = useState(null);

      useEffect(() => {
        if (task) {
          const normalizedTask = normalizeTask(task) || task;
          setFormData({
            ...normalizedTask,
            recurring: normalizeRecurring(normalizedTask.recurring),
            dependsOn: Array.isArray(normalizedTask.dependsOn) ? normalizedTask.dependsOn : [],
            linkedTo: Array.isArray(normalizedTask.linkedTo) ? normalizedTask.linkedTo : []
          });
          setSuggestedCategory(null);
          setSuggestedOwner(null);
        } else {
          setFormData({
            title: '',
            description: '',
            priority: 3,
            category: '',
            dueDate: '',
            assignedTo: 'unallocated',
            link: '',
            recurring: null,
            dependsOn: [],
            linkedTo: []
          });
          setSuggestedCategory(null);
          setSuggestedOwner(null);
        }
      }, [task, isOpen]);

      // Predict category when title changes
      useEffect(() => {
        if (formData.title.length > 2 && !formData.category) {
          const predicted = predictCategory(formData.title, categories, formData.description, categoryRules);
          setSuggestedCategory(predicted);
        } else {
          setSuggestedCategory(null);
        }
      }, [formData.title, formData.category, formData.description, categories, categoryRules]);

      // Predict owner when title changes
      useEffect(() => {
        if (formData.title.length > 2) {
          const suggestedCategoryId = formData.category || suggestedCategory?.id;
          const predictedOwner = predictOwner(formData.title, suggestedCategoryId, ownerModel, formData.description, ownerKeywords);
          if (predictedOwner && predictedOwner !== formData.assignedTo) {
            setSuggestedOwner(predictedOwner);
            return;
          }
        }
        setSuggestedOwner(null);
      }, [formData.title, formData.category, formData.description, formData.assignedTo, suggestedCategory, ownerModel, ownerKeywords]);

      if (!isOpen) return null;

      const availableTasks = Array.isArray(allTasks)
        ? allTasks
          .filter(t => t.id !== task?.id)
          .slice()
          .sort((a, b) => (a.title || '').localeCompare(b.title || ''))
        : [];

      const toggleListValue = (list, id) => {
        if (list.includes(id)) return list.filter(item => item !== id);
        return [...list, id];
      };

      const handleSubmit = (e) => {
        e.preventDefault();
        if (!formData.title.trim()) return;
        onSave({ ...task, ...formData, id: task?.id || generateId(), createdAt: task?.createdAt || new Date().toISOString() });
        onClose();
      };

      const acceptSuggestion = () => {
        if (suggestedCategory) {
          setFormData({ ...formData, category: suggestedCategory.id });
          setSuggestedCategory(null);
        }
      };

      const acceptOwnerSuggestion = () => {
        if (suggestedOwner) {
          setFormData({ ...formData, assignedTo: suggestedOwner });
          setSuggestedOwner(null);
        }
      };
      const handleDelete = () => {
        if (!task || !onDelete) return;
        if (!window.confirm('Delete this task?')) return;
        onDelete(task.id);
        onClose();
      };

      return (
        <div className="modal-overlay" onClick={onClose}>
          <div className="modal task-modal animate-modal-in" onClick={e => e.stopPropagation()}>
            <div className="modal-header">
              <h3 className="modal-title">{task ? 'Edit Task' : 'New Task'}</h3>
              <Tooltip text="Close">
                <button onClick={onClose} className="modal-close"><XIcon /></button>
              </Tooltip>
            </div>
            <form onSubmit={handleSubmit} className="modal-body">
              <div className="form-group">
                <label>What needs to be done?</label>
                <input
                  type="text"
                  value={formData.title}
                  onChange={(e) => setFormData({ ...formData, title: e.target.value })}
                  className="form-input"
                  placeholder="Enter task title..."
                  autoFocus
                />
              </div>

              {suggestedCategory && !formData.category && (
                <div className="ai-suggestion">
                  <span className="ai-suggestion-icon">🤖</span>
                  <span className="ai-suggestion-text">
                    Suggested category: <strong>{suggestedCategory.icon} {suggestedCategory.name}</strong>
                  </span>
                  <button type="button" onClick={acceptSuggestion} className="ai-suggestion-btn">Apply</button>
                </div>
              )}

              <div className="form-group">
                <label>Details (optional)</label>
                <textarea
                  value={formData.description}
                  onChange={(e) => setFormData({ ...formData, description: e.target.value })}
                  className="form-input"
                  rows={2}
                  placeholder="Add more context..."
                />
              </div>
              <div className="form-row">
                <div className="form-group">
                  <label>Assign to</label>
                  <select value={formData.assignedTo} onChange={(e) => setFormData({ ...formData, assignedTo: e.target.value })} className="form-select">
                    <option value="unallocated">Unassigned</option>
                    <option value="david">David</option>
                    <option value="sammy">Sammy</option>
                  </select>
                </div>
                <div className="form-group">
                  <label>Priority</label>
                  <div className="star-input">
                    <StarRating rating={formData.priority} onChange={(r) => setFormData({ ...formData, priority: r })} size={22} />
                  </div>
                </div>
              </div>
              {suggestedOwner && (
                <div className="ai-suggestion">
                  <span className="ai-suggestion-icon">🤖</span>
                  <span className="ai-suggestion-text">
                    Suggested owner: <strong>{suggestedOwner.charAt(0).toUpperCase() + suggestedOwner.slice(1)}</strong>
                  </span>
                  <button type="button" onClick={acceptOwnerSuggestion} className="ai-suggestion-btn">Assign</button>
                </div>
              )}
              <div className="form-row">
                <div className="form-group">
                  <label>Category</label>
                  <select value={formData.category} onChange={(e) => { setFormData({ ...formData, category: e.target.value }); setSuggestedCategory(null); }} className="form-select">
                    <option value="">No category</option>
                    {categories.map(cat => <option key={cat.id} value={cat.id}>{cat.icon} {cat.name}</option>)}
                  </select>
                </div>
                <div className="form-group">
                  <label>Due date</label>
                  <input type="date" value={formData.dueDate} onChange={(e) => setFormData({ ...formData, dueDate: e.target.value })} className="form-input" />
                </div>
              </div>
              <div className="form-group">
                <label>Hyperlink (optional)</label>
                <input
                  type="url"
                  value={formData.link}
                  onChange={(e) => setFormData({ ...formData, link: e.target.value })}
                  className="form-input"
                  placeholder="https://example.com"
                />
              </div>
              <div className="form-row">
                <div className="form-group">
                  <label>Repeat</label>
                  <select
                    value={formData.recurring?.type || ''}
                    onChange={(e) => {
                      const nextType = e.target.value;
                      const fallbackDay = formData.recurring?.dayOfWeek ?? new Date().getDay();
                      setFormData({ ...formData, recurring: buildRecurringConfig(nextType, fallbackDay) });
                    }}
                    className="form-select"
                  >
                    <option value="">Does not repeat</option>
                    <option value="daily">Daily</option>
                    <option value="weekly">Weekly</option>
                    <option value="monthly">Monthly</option>
                    <option value="specific-day">Specific day</option>
                  </select>
                </div>
                {formData.recurring?.type === 'specific-day' && (
                  <div className="form-group">
                    <label>Repeat on</label>
                    <select
                      value={Number.isInteger(formData.recurring?.dayOfWeek) ? formData.recurring.dayOfWeek : new Date().getDay()}
                      onChange={(e) => setFormData({ ...formData, recurring: buildRecurringConfig('specific-day', Number(e.target.value)) })}
                      className="form-select"
                    >
                      {WEEKDAYS.map((day, index) => (
                        <option key={day} value={index}>{day}</option>
                      ))}
                    </select>
                  </div>
                )}
              </div>
              <div className="relationship-section">
                <div className="form-group">
                  <label>Dependencies</label>
                  <div className="relationship-list">
                    {availableTasks.length === 0 ? (
                      <div className="relationship-empty">No other tasks available</div>
                    ) : (
                      availableTasks.map(item => (
                        <label key={`dep-${item.id}`} className="relationship-item">
                          <input
                            type="checkbox"
                            checked={formData.dependsOn.includes(item.id)}
                            onChange={() => setFormData({ ...formData, dependsOn: toggleListValue(formData.dependsOn, item.id) })}
                          />
                          <span className="relationship-title">{item.title}</span>
                          {item.completedAt && <span className="relationship-status">Done</span>}
                        </label>
                      ))
                    )}
                  </div>
                </div>
                <div className="form-group">
                  <label>Linked tasks</label>
                  <div className="relationship-list">
                    {availableTasks.length === 0 ? (
                      <div className="relationship-empty">No other tasks available</div>
                    ) : (
                      availableTasks.map(item => (
                        <label key={`link-${item.id}`} className="relationship-item">
                          <input
                            type="checkbox"
                            checked={formData.linkedTo.includes(item.id)}
                            onChange={() => setFormData({ ...formData, linkedTo: toggleListValue(formData.linkedTo, item.id) })}
                          />
                          <span className="relationship-title">{item.title}</span>
                          {item.completedAt && <span className="relationship-status">Done</span>}
                        </label>
                      ))
                    )}
                  </div>
                </div>
              </div>
              <div className="form-actions">
                {task && (
                  <button type="button" onClick={handleDelete} className="btn btn-danger">Delete</button>
                )}
                <button type="button" onClick={onClose} className="btn btn-secondary">Cancel</button>
                <button type="submit" className="btn btn-primary">{task ? 'Save Changes' : 'Create Task'}</button>
              </div>
            </form>
          </div>
        </div>
      );
    };

    // Category Modal
    const CategoryModal = ({ isOpen, onClose, categories, onSave }) => {
      const [newCategory, setNewCategory] = useState({ name: '', color: '#6366F1', icon: '📌' });
      const [localCategories, setLocalCategories] = useState(categories);

      useEffect(() => { setLocalCategories(categories); }, [categories, isOpen]);

      if (!isOpen) return null;

      const handleAdd = () => {
        if (!newCategory.name.trim()) return;
        const id = newCategory.name.toLowerCase().replace(/\s+/g, '_');
        const bg = newCategory.color + '20';
        setLocalCategories([...localCategories, { ...newCategory, id, bg }]);
        setNewCategory({ name: '', color: '#6366F1', icon: '📌' });
      };

      const ICON_OPTIONS = ['📌', '🏠', '📋', '🛒', '💼', '❤️', '💰', '🎯', '📚', '✈️', '🎨', '🔧', '📦', '🎁', '🌱', '⭐'];

      return (
        <div className="modal-overlay" onClick={onClose}>
          <div className="modal animate-modal-in" onClick={e => e.stopPropagation()}>
            <div className="modal-header">
              <h3 className="modal-title">Manage Categories</h3>
              <button onClick={onClose} className="modal-close"><XIcon /></button>
            </div>
            <div className="modal-body">
              <div className="category-add">
                <select 
                  value={newCategory.icon} 
                  onChange={(e) => setNewCategory({ ...newCategory, icon: e.target.value })}
                  style={{ width: '3.5rem', padding: '0.5rem', fontSize: '1.25rem', background: '#f9fafb', border: 'none', borderRadius: '0.75rem', cursor: 'pointer' }}
                >
                  {ICON_OPTIONS.map(icon => <option key={icon} value={icon}>{icon}</option>)}
                </select>
                <input
                  type="text"
                  value={newCategory.name}
                  onChange={(e) => setNewCategory({ ...newCategory, name: e.target.value })}
                  placeholder="Category name"
                  className="form-input"
                  style={{ flex: 1 }}
                  onKeyDown={(e) => e.key === 'Enter' && handleAdd()}
                />
                <input
                  type="color"
                  value={newCategory.color}
                  onChange={(e) => setNewCategory({ ...newCategory, color: e.target.value })}
                  className="color-input"
                />
                <Tooltip text="Add category">
                  <button onClick={handleAdd} className="category-add-btn"><PlusIcon /></button>
                </Tooltip>
              </div>
              <div className="category-list">
                {localCategories.map(cat => (
                  <div key={cat.id} className="category-item">
                    <div className="category-item-info">
                      <span className="category-icon">{cat.icon}</span>
                      <div className="category-color" style={{ backgroundColor: cat.color }} />
                      <span className="category-name">{cat.name}</span>
                    </div>
                    <Tooltip text="Remove category">
                      <button onClick={() => setLocalCategories(localCategories.filter(c => c.id !== cat.id))} className="category-remove">
                        <XIcon />
                      </button>
                    </Tooltip>
                  </div>
                ))}
              </div>
              <button onClick={() => { onSave(localCategories); onClose(); }} className="btn btn-primary" style={{ width: '100%' }}>
                Save Categories
              </button>
            </div>
          </div>
        </div>
      );
    };

    const SuggestionModal = ({ isOpen, onClose, categories, categoryRules, ownerKeywords, completedTasks, onSave }) => {
      const [activeTab, setActiveTab] = useState('categories');
      const [localCategoryText, setLocalCategoryText] = useState({});
      const [localOwnerText, setLocalOwnerText] = useState({});
      const [historySummary, setHistorySummary] = useState('');

      useEffect(() => {
        if (!isOpen) return;
        setActiveTab('categories');
        setLocalCategoryText(buildCategoryRuleText(categoryRules, categories));
        setLocalOwnerText(buildOwnerKeywordText(ownerKeywords));
        setHistorySummary('');
      }, [isOpen, categoryRules, ownerKeywords, categories]);

      if (!isOpen) return null;

      const completedCount = Array.isArray(completedTasks) ? completedTasks.length : 0;
      const completedLabel = completedCount === 1 ? 'task' : 'tasks';
      const canGenerate = completedCount > 0;
      const historyNote = canGenerate
        ? `Use ${completedCount} completed ${completedLabel} to suggest additional keywords.`
        : 'Complete a task to unlock history-based keyword suggestions.';

      const updateCategoryText = (categoryId, field, value) => {
        setLocalCategoryText((prev) => ({
          ...prev,
          [categoryId]: {
            ...(prev[categoryId] || { strong: '', medium: '', light: '' }),
            [field]: value
          }
        }));
      };

      const updateOwnerText = (owner, value) => {
        setLocalOwnerText((prev) => ({
          ...prev,
          [owner]: value
        }));
      };

      const handleGenerateFromHistory = () => {
        if (!Array.isArray(completedTasks) || completedTasks.length === 0) {
          setHistorySummary('No completed tasks to scan yet.');
          return;
        }

        const existingCategoryRules = parseCategoryRuleText(localCategoryText, categories);
        const existingOwnerKeywords = parseOwnerKeywordText(localOwnerText);
        const { categorySuggestions, ownerSuggestions } = buildHistoryKeywordSuggestions(
          completedTasks,
          categories,
          existingCategoryRules,
          existingOwnerKeywords
        );

        const nextCategoryText = (Array.isArray(categories) ? categories : []).reduce((acc, category) => {
          const current = localCategoryText[category.id] || { strong: '', medium: '', light: '' };
          const suggestions = categorySuggestions[category.id] || { strong: [], medium: [], light: [] };
          acc[category.id] = {
            strong: mergeKeywordList(current.strong, suggestions.strong),
            medium: mergeKeywordList(current.medium, suggestions.medium),
            light: mergeKeywordList(current.light, suggestions.light)
          };
          return acc;
        }, {});

        const nextOwnerText = OWNER_IDS.reduce((acc, owner) => {
          acc[owner] = mergeKeywordList(localOwnerText[owner] || '', ownerSuggestions[owner] || []);
          return acc;
        }, {});

        const previousCategoryCount = countCategoryRuleTerms(existingCategoryRules, categories);
        const previousOwnerCount = countOwnerRuleTerms(existingOwnerKeywords);
        const nextCategoryCount = countCategoryRuleTerms(parseCategoryRuleText(nextCategoryText, categories), categories);
        const nextOwnerCount = countOwnerRuleTerms(parseOwnerKeywordText(nextOwnerText));
        const addedCategory = Math.max(0, nextCategoryCount - previousCategoryCount);
        const addedOwner = Math.max(0, nextOwnerCount - previousOwnerCount);

        setLocalCategoryText(nextCategoryText);
        setLocalOwnerText(nextOwnerText);

        if (!addedCategory && !addedOwner) {
          setHistorySummary(`No new keywords found from ${completedCount} completed ${completedLabel}.`);
          return;
        }
        const categoryLabel = addedCategory === 1 ? 'keyword' : 'keywords';
        const ownerLabel = addedOwner === 1 ? 'keyword' : 'keywords';
        setHistorySummary(`Added ${addedCategory} category ${categoryLabel} and ${addedOwner} owner ${ownerLabel} from ${completedCount} completed ${completedLabel}.`);
      };

      const handleSave = () => {
        onSave({
          categoryRules: parseCategoryRuleText(localCategoryText, categories),
          ownerKeywords: parseOwnerKeywordText(localOwnerText)
        });
        onClose();
      };

      return (
        <div className="modal-overlay" onClick={onClose}>
          <div className="modal suggestion-modal animate-modal-in" onClick={e => e.stopPropagation()}>
            <div className="modal-header">
              <h3 className="modal-title">Suggestion Rules</h3>
              <button onClick={onClose} className="modal-close"><XIcon /></button>
            </div>
            <div className="modal-body">
              <div className="suggestion-tabs">
                <button
                  type="button"
                  className={`suggestion-tab ${activeTab === 'categories' ? 'active' : ''}`}
                  onClick={() => setActiveTab('categories')}
                >
                  Categories
                </button>
                <button
                  type="button"
                  className={`suggestion-tab ${activeTab === 'owners' ? 'active' : ''}`}
                  onClick={() => setActiveTab('owners')}
                >
                  Owners
                </button>
              </div>

              <div className="suggestion-toolbar">
                <div className="suggestion-note">{historyNote}</div>
                <button
                  type="button"
                  className="btn btn-secondary suggestion-generate-btn"
                  onClick={handleGenerateFromHistory}
                  disabled={!canGenerate}
                >
                  Generate from history
                </button>
              </div>
              {historySummary && (
                <div className="suggestion-summary">{historySummary}</div>
              )}

              {activeTab === 'categories' ? (
                <>
                  <div className="suggestion-note">
                    Keywords can be reused across owners and categories. Conflict rule: if two categories score within {CATEGORY_CONFLICT_MARGIN} points, no category is suggested.
                  </div>
                  <div className="suggestion-list">
                    {categories.map((category) => {
                      const text = localCategoryText[category.id] || { strong: '', medium: '', light: '' };
                      return (
                        <div key={category.id} className="suggestion-card">
                          <div className="suggestion-card-header">
                            {category.icon && <span>{category.icon}</span>}
                            <span>{category.name}</span>
                          </div>
                          <div className="suggestion-fields">
                            <div className="suggestion-field">
                              <label>Strong keywords</label>
                              <textarea
                                className="suggestion-input"
                                rows={2}
                                value={text.strong}
                                onChange={(e) => updateCategoryText(category.id, 'strong', e.target.value)}
                                placeholder="comma or new line separated"
                              />
                            </div>
                            <div className="suggestion-field">
                              <label>Medium keywords</label>
                              <textarea
                                className="suggestion-input"
                                rows={2}
                                value={text.medium}
                                onChange={(e) => updateCategoryText(category.id, 'medium', e.target.value)}
                                placeholder="comma or new line separated"
                              />
                            </div>
                            <div className="suggestion-field">
                              <label>Light keywords</label>
                              <textarea
                                className="suggestion-input"
                                rows={2}
                                value={text.light}
                                onChange={(e) => updateCategoryText(category.id, 'light', e.target.value)}
                                placeholder="comma or new line separated"
                              />
                            </div>
                          </div>
                        </div>
                      );
                    })}
                  </div>
                </>
              ) : (
                <>
                  <div className="suggestion-note">
                    Owner keywords influence suggestions. You can reuse any words from category lists.
                  </div>
                  <div className="suggestion-list">
                    {OWNER_IDS.map((owner) => (
                      <div key={owner} className="suggestion-card">
                        <div className="suggestion-card-header">
                          <span>{owner.charAt(0).toUpperCase() + owner.slice(1)}</span>
                        </div>
                        <div className="suggestion-fields suggestion-fields-single">
                          <div className="suggestion-field">
                            <label>Owner keywords</label>
                            <textarea
                              className="suggestion-input"
                              rows={2}
                              value={localOwnerText[owner] || ''}
                              onChange={(e) => updateOwnerText(owner, e.target.value)}
                              placeholder="comma or new line separated"
                            />
                          </div>
                        </div>
                      </div>
                    ))}
                  </div>
                </>
              )}

              <div className="suggestion-actions">
                <button type="button" onClick={onClose} className="btn btn-secondary">Cancel</button>
                <button type="button" onClick={handleSave} className="btn btn-primary">Save Rules</button>
              </div>
            </div>
          </div>
        </div>
      );
    };

    const CollapsibleSection = ({ title, subtitle, badge = null, badgeClass = '', className = '', defaultOpen = false, children }) => {
      const [isOpen, setIsOpen] = useState(defaultOpen);
      return (
        <div className={`contribution-card collapsible-card ${className}`}>
          <button
            type="button"
            className="collapsible-header"
            onClick={() => setIsOpen(prev => !prev)}
            aria-expanded={isOpen}
          >
            <div>
              <div className="collapsible-title-row">
                {badge && (
                  <span className={`person-badge ${badgeClass}`} aria-hidden="true">
                    {badge}
                  </span>
                )}
                <span className="collapsible-title">{title}</span>
              </div>
              {subtitle && <div className="collapsible-subtitle">{subtitle}</div>}
            </div>
            <span className="collapsible-caret" aria-hidden="true">{isOpen ? '-' : '+'}</span>
          </button>
          {isOpen && (
            <div className="collapsible-body">
              {children}
            </div>
          )}
        </div>
      );
    };

    // Dashboard
    const Dashboard = ({ tasks, completedTasks, categories, streaks }) => {
      const [dateRange, setDateRange] = useState({
        start: new Date(Date.now() - 28 * 24 * 60 * 60 * 1000).toISOString().split('T')[0],
        end: new Date().toISOString().split('T')[0]
      });
      const users = ['david', 'sammy'];
      const chartRef = useRef(null);
      const [chartSize, setChartSize] = useState({ width: 0, height: 0 });
      const [hoverIndex, setHoverIndex] = useState(null);

      const stats = useMemo(() => {
        const startDate = new Date(dateRange.start);
        const endDate = new Date(dateRange.end);
        startDate.setHours(0, 0, 0, 0);
        endDate.setHours(23, 59, 59, 999);

        const filteredCompleted = completedTasks.filter(t => {
          const completedAt = new Date(t.completedAt);
          return completedAt >= startDate && completedAt <= endDate;
        });

        const completedByUser = { david: [], sammy: [] };
        filteredCompleted.forEach(task => {
          if (completedByUser[task.assignedTo]) completedByUser[task.assignedTo].push(task);
        });

        const pendingByUser = { david: [], sammy: [] };
        tasks.forEach(task => {
          if (pendingByUser[task.assignedTo]) pendingByUser[task.assignedTo].push(task);
        });

        const dayBuckets = {};
        filteredCompleted.forEach((task, index) => {
          if (!users.includes(task.assignedTo)) return;
          if (!task.completedAt) return;
          const completedAt = new Date(task.completedAt);
          if (Number.isNaN(completedAt.getTime())) return;
          const dayKey = getDateKey(completedAt);
          if (!dayBuckets[dayKey]) dayBuckets[dayKey] = [];
          dayBuckets[dayKey].push({ task, timestamp: completedAt.getTime(), index });
        });

        const firstFinishCounts = { david: 0, sammy: 0 };
        const firstPriorityCounts = { david: 0, sammy: 0 };
        Object.values(dayBuckets).forEach((entries) => {
          if (!entries.length) return;
          const sorted = entries.slice().sort((a, b) => {
            if (a.timestamp !== b.timestamp) return a.timestamp - b.timestamp;
            return a.index - b.index;
          });
          const first = sorted[0];
          if (first && firstFinishCounts[first.task.assignedTo] != null) {
            firstFinishCounts[first.task.assignedTo] += 1;
          }
          const firstPriority = sorted.find(item => item.task.priority === PRIORITY_MAX);
          if (firstPriority && firstPriorityCounts[firstPriority.task.assignedTo] != null) {
            firstPriorityCounts[firstPriority.task.assignedTo] += 1;
          }
        });

        const byUser = users.reduce((acc, user) => {
          const completed = completedByUser[user] || [];
          const pending = pendingByUser[user] || [];
          const completedStars = completed.reduce((sum, task) => sum + task.priority, 0);
          const pendingStars = pending.reduce((sum, task) => sum + task.priority, 0);
          const byCategory = {};
          completed.forEach(task => {
            const cat = task.category || 'uncategorized';
            if (!byCategory[cat]) byCategory[cat] = { count: 0, stars: 0 };
            byCategory[cat].count += 1;
            byCategory[cat].stars += task.priority;
          });
          acc[user] = {
            completedTasks: completed.length,
            completedStars,
            pendingTasks: pending.length,
            pendingStars,
            byCategory,
            firstFinishCount: firstFinishCounts[user] || 0,
            firstPriorityCount: firstPriorityCounts[user] || 0
          };
          return acc;
        }, {});

        const overallByCategory = {};
        const overallCompletedStars = filteredCompleted.reduce((sum, task) => sum + task.priority, 0);
        const overallPendingStars = tasks.reduce((sum, task) => sum + task.priority, 0);
        filteredCompleted.forEach(task => {
          const cat = task.category || 'uncategorized';
          if (!overallByCategory[cat]) overallByCategory[cat] = { count: 0, stars: 0 };
          overallByCategory[cat].count += 1;
          overallByCategory[cat].stars += task.priority;
        });
        const overall = {
          completedTasks: filteredCompleted.length,
          completedStars: overallCompletedStars,
          pendingTasks: tasks.length,
          pendingStars: overallPendingStars,
          byCategory: overallByCategory
        };

        const dailyTotals = {};
        filteredCompleted.forEach(task => {
          const dayKey = getDateKey(task.completedAt);
          if (!dailyTotals[dayKey]) dailyTotals[dayKey] = { david: 0, sammy: 0 };
          if (task.assignedTo === 'david') dailyTotals[dayKey].david += task.priority;
          else if (task.assignedTo === 'sammy') dailyTotals[dayKey].sammy += task.priority;
        });

        const dateKeys = [];
        const cursor = new Date(startDate);
        while (cursor <= endDate) {
          dateKeys.push(getDateKey(cursor));
          cursor.setDate(cursor.getDate() + 1);
        }

        const dailySeries = dateKeys.map((key) => {
          const totals = dailyTotals[key] || { david: 0, sammy: 0 };
          return { date: key, david: totals.david, sammy: totals.sammy };
        });
        const maxDailyStars = Math.max(
          ...dailySeries.map(item => Math.max(item.david, item.sammy)),
          1
        );

        return { byUser, overall, dailySeries, maxDailyStars };
      }, [completedTasks, tasks, dateRange]);

      const achievementsByUser = useMemo(() => {
        const buildAchievement = (id, title, description, icon, current, goal) => {
          const safeCurrent = Number.isFinite(current) ? current : 0;
          const progressValue = Math.min(safeCurrent, goal);
          return {
            id,
            title,
            description,
            icon,
            earned: safeCurrent >= goal,
            progress: `${progressValue}/${goal}`
          };
        };

        return users.reduce((acc, user) => {
          const userCompleted = completedTasks.filter(t => t.assignedTo === user);
          const totalCompleted = userCompleted.length;
          const priorityCompleted = userCompleted.filter(t => t.priority === PRIORITY_MAX).length;
          const totalStars = userCompleted.reduce((sum, t) => sum + t.priority, 0);
          const categoryCount = new Set(userCompleted.map(t => t.category).filter(Boolean)).size;
          const weekendCompleted = userCompleted.filter(t => {
            if (!t.completedAt) return false;
            const completedAt = new Date(t.completedAt);
            if (Number.isNaN(completedAt.getTime())) return false;
            const day = completedAt.getDay();
            return day === 0 || day === 6;
          }).length;
          const earlyCompleted = userCompleted.filter(t => {
            if (!t.completedAt) return false;
            const completedAt = new Date(t.completedAt);
            if (Number.isNaN(completedAt.getTime())) return false;
            return completedAt.getHours() < 9;
          }).length;
          const lateCompleted = userCompleted.filter(t => {
            if (!t.completedAt) return false;
            const completedAt = new Date(t.completedAt);
            if (Number.isNaN(completedAt.getTime())) return false;
            return completedAt.getHours() >= 21;
          }).length;
          const activeDays = new Set(userCompleted.map(t => getDateKey(t.completedAt))).size;
          const maxStreak = Number.isFinite(streaks?.[user]?.longest) ? streaks[user].longest : 0;

          acc[user] = [
            buildAchievement('first-finish', 'First Finish', 'Complete your first task', '*', totalCompleted, 1),
            buildAchievement('steady-10', 'Consistent Ten', 'Complete 10 tasks', '#', totalCompleted, 10),
            buildAchievement('task-machine', 'Task Machine', 'Complete 50 tasks', '+', totalCompleted, 50),
            buildAchievement('century-club', 'Century Club', 'Complete 100 tasks', 'C', totalCompleted, 100),
            buildAchievement('priority-hunter', 'Priority Hunter', 'Complete 10 priority-5 tasks', '!', priorityCompleted, 10),
            buildAchievement('priority-master', 'Priority Master', 'Complete 25 priority-5 tasks', '!!', priorityCompleted, 25),
            buildAchievement('star-collector', 'Star Collector', 'Earn 100 total stars', '$', totalStars, 100),
            buildAchievement('star-hoarder', 'Star Hoarder', 'Earn 250 total stars', '$$', totalStars, 250),
            buildAchievement('variety-pack', 'Variety Pack', 'Complete tasks in 6 categories', '@', categoryCount, 6),
            buildAchievement('category-master', 'Category Master', 'Complete tasks in 10 categories', '@@', categoryCount, 10),
            buildAchievement('weekend-warrior', 'Weekend Warrior', 'Complete 8 weekend tasks', '^', weekendCompleted, 8),
            buildAchievement('early-riser', 'Early Riser', 'Complete 8 tasks before 9am', 'AM', earlyCompleted, 8),
            buildAchievement('night-owl', 'Night Owl', 'Complete 8 tasks after 9pm', 'PM', lateCompleted, 8),
            buildAchievement('consistent-days', 'Consistency', 'Complete tasks on 20 different days', '=', activeDays, 20),
            buildAchievement('streak-ace', 'Streak Ace', 'Reach a 7-day priority-5 streak', '7', maxStreak, 7),
            buildAchievement('streak-elite', 'Streak Elite', 'Reach a 14-day priority-5 streak', '14', maxStreak, 14),
            buildAchievement('streak-titan', 'Streak Titan', 'Reach a 30-day priority-5 streak', '30', maxStreak, 30)
          ];
          return acc;
        }, {});
      }, [completedTasks, streaks, users]);

      useEffect(() => {
        const element = chartRef.current;
        if (!element) return;
        const updateSize = () => {
          const rect = element.getBoundingClientRect();
          if (rect.width && rect.height) {
            setChartSize({ width: rect.width, height: rect.height });
          }
        };
        updateSize();
        if (typeof ResizeObserver === 'undefined') {
          window.addEventListener('resize', updateSize);
          return () => window.removeEventListener('resize', updateSize);
        }
        const observer = new ResizeObserver(() => updateSize());
        observer.observe(element);
        return () => observer.disconnect();
      }, []);

      const formatDayLabel = (dayKey) => new Date(dayKey).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
      const dailySeries = stats.dailySeries;
      const maxDailyStars = stats.maxDailyStars;
      const overallStats = stats.overall || { completedTasks: 0, completedStars: 0, pendingTasks: 0, pendingStars: 0, byCategory: {} };
      const clampValue = (value, min, max) => Math.min(max, Math.max(min, value));

      const getLinePoints = (series, key, maxValue) => {
        if (!series.length) return [];
        const step = series.length === 1 ? 0 : 100 / (series.length - 1);
        return series.map((point, index) => ({
          x: step * index,
          y: 100 - (point[key] / maxValue) * 100
        }));
      };

      const buildSmoothPath = (points) => {
        if (!points.length) return '';
        if (points.length === 1) {
          return `M ${points[0].x} ${points[0].y}`;
        }
        if (points.length === 2) {
          return `M ${points[0].x} ${points[0].y} L ${points[1].x} ${points[1].y}`;
        }
        let d = `M ${points[0].x} ${points[0].y}`;
        for (let i = 1; i < points.length - 1; i += 1) {
          const current = points[i];
          const next = points[i + 1];
          const midX = (current.x + next.x) / 2;
          const midY = (current.y + next.y) / 2;
          d += ` Q ${current.x} ${current.y} ${midX} ${midY}`;
        }
        const last = points[points.length - 1];
        d += ` T ${last.x} ${last.y}`;
        return d;
      };

      const buildAreaPath = (points) => {
        if (!points.length) return '';
        const linePath = buildSmoothPath(points);
        if (!linePath) return '';
        const last = points[points.length - 1];
        const first = points[0];
        return `${linePath} L ${last.x} 100 L ${first.x} 100 Z`;
      };

      const davidPoints = getLinePoints(dailySeries, 'david', maxDailyStars);
      const sammyPoints = getLinePoints(dailySeries, 'sammy', maxDailyStars);
      const davidLine = buildSmoothPath(davidPoints);
      const sammyLine = buildSmoothPath(sammyPoints);
      const davidArea = buildAreaPath(davidPoints);
      const sammyArea = buildAreaPath(sammyPoints);
      const hasChartSize = chartSize.width > 0 && chartSize.height > 0;
      const safeWidth = hasChartSize ? chartSize.width : 1;
      const safeHeight = hasChartSize ? chartSize.height : 1;
      const dotSize = 1.1;
      const dotRx = (dotSize * 100) / safeWidth;
      const dotRy = (dotSize * 100) / safeHeight;
      const hoverDotSize = 2;
      const hoverDotRx = (hoverDotSize * 100) / safeWidth;
      const hoverDotRy = (hoverDotSize * 100) / safeHeight;
      const yTicks = [maxDailyStars, Math.round(maxDailyStars / 2), 0].filter(
        (value, index, arr) => arr.indexOf(value) === index
      );
      const hoverData = hoverIndex != null ? dailySeries[hoverIndex] : null;
      const hoverDavid = hoverIndex != null ? davidPoints[hoverIndex] : null;
      const hoverSammy = hoverIndex != null ? sammyPoints[hoverIndex] : null;
      const hoverLineX = hoverDavid?.x ?? hoverSammy?.x ?? 0;
      const hoverTop = Math.min(hoverDavid?.y ?? 100, hoverSammy?.y ?? 100);
      const tooltipX = clampValue(hoverLineX, 8, 92);
      const tooltipY = clampValue(hoverTop - 12, 6, 88);

      const handleChartMove = (event) => {
        if (!chartRef.current || dailySeries.length === 0) return;
        const rect = chartRef.current.getBoundingClientRect();
        const x = event.clientX - rect.left;
        const ratio = rect.width ? x / rect.width : 0;
        const index = Math.round(ratio * (dailySeries.length - 1));
        const clamped = clampValue(index, 0, dailySeries.length - 1);
        setHoverIndex(clamped);
      };

      const handleChartLeave = () => setHoverIndex(null);

      return (
        <div className="dashboard">
          <div className="date-range">
            <div className="date-range-inner">
              <span className="date-range-label">Date Range</span>
              <div className="date-range-inputs">
                <Tooltip text="Start date">
                  <input type="date" value={dateRange.start} onChange={(e) => setDateRange({ ...dateRange, start: e.target.value })} className="date-input" />
                </Tooltip>
                <span className="date-separator">to</span>
                <Tooltip text="End date">
                  <input type="date" value={dateRange.end} onChange={(e) => setDateRange({ ...dateRange, end: e.target.value })} className="date-input" />
                </Tooltip>
              </div>
            </div>
          </div>

          <CollapsibleSection
            title="Overall Stats"
            subtitle={`${overallStats.completedTasks} done | ${overallStats.completedStars} stars`}
          >
            <div className="section-block">
              <div className="stats-grid">
                <div className="stat-card">
                  <div className="stat-label">Tasks Done</div>
                  <div className="stat-value" style={{ color: '#111827' }}>{overallStats.completedTasks}</div>
                </div>
                <div className="stat-card">
                  <div className="stat-label">Stars Earned</div>
                  <div className="stat-value" style={{ color: '#f59e0b' }}>{overallStats.completedStars}</div>
                </div>
                <div className="stat-card">
                  <div className="stat-label">Pending</div>
                  <div className="stat-value" style={{ color: '#6b7280' }}>{overallStats.pendingTasks}</div>
                </div>
                <div className="stat-card">
                  <div className="stat-label">Pending Stars</div>
                  <div className="stat-value" style={{ color: '#9ca3af' }}>{overallStats.pendingStars}</div>
                </div>
              </div>
            </div>

            <div className="section-block">
              <div className="section-title">Daily Stars</div>
              <div className="daily-chart">
                <div className="daily-chart-canvas">
                  <svg
                    ref={chartRef}
                    viewBox="0 0 100 100"
                    preserveAspectRatio="none"
                    onMouseMove={handleChartMove}
                    onMouseLeave={handleChartLeave}
                  >
                  <defs>
                    <linearGradient id="daily-line-david" x1="0" y1="0" x2="1" y2="1">
                      <stop offset="0" stopColor="#3b82f6" />
                      <stop offset="1" stopColor="#1d4ed8" />
                    </linearGradient>
                    <linearGradient id="daily-line-sammy" x1="0" y1="0" x2="1" y2="1">
                      <stop offset="0" stopColor="#ec4899" />
                      <stop offset="1" stopColor="#be123c" />
                    </linearGradient>
                    <linearGradient id="daily-fill-david" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="0" stopColor="#3b82f6" stopOpacity="0.45" />
                      <stop offset="1" stopColor="#3b82f6" stopOpacity="0" />
                    </linearGradient>
                    <linearGradient id="daily-fill-sammy" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="0" stopColor="#ec4899" stopOpacity="0.45" />
                      <stop offset="1" stopColor="#ec4899" stopOpacity="0" />
                    </linearGradient>
                  </defs>
                  <g className="daily-chart-grid">
                    <line x1="0" y1="0" x2="100" y2="0" />
                    <line x1="0" y1="25" x2="100" y2="25" />
                    <line x1="0" y1="50" x2="100" y2="50" />
                    <line x1="0" y1="75" x2="100" y2="75" />
                    <line x1="0" y1="100" x2="100" y2="100" />
                  </g>
                  <line className="daily-axis-line" x1="0" y1="0" x2="0" y2="100" />
                  <line className="daily-axis-line" x1="0" y1="100" x2="100" y2="100" />
                  <g className="daily-axis-y">
                    {yTicks.map((value) => {
                      const y = 100 - (value / maxDailyStars) * 100;
                      return (
                        <text key={`tick-${value}`} x="2" y={clampValue(y, 4, 96)} alignmentBaseline="middle">
                          {value}
                        </text>
                      );
                    })}
                  </g>
                  <path className="daily-area david" d={davidArea} fill="url(#daily-fill-david)" />
                  <path className="daily-area sammy" d={sammyArea} fill="url(#daily-fill-sammy)" />
                  <path className="daily-line david" d={davidLine} stroke="url(#daily-line-david)" />
                  <path className="daily-line sammy" d={sammyLine} stroke="url(#daily-line-sammy)" />
                  {hasChartSize && davidPoints.map((point, index) => (
                    <ellipse
                      key={`david-${dailySeries[index]?.date || index}`}
                      className="daily-dot david"
                      cx={point.x}
                      cy={point.y}
                      rx={dotRx}
                      ry={dotRy}
                    />
                  ))}
                  {hasChartSize && sammyPoints.map((point, index) => (
                    <ellipse
                      key={`sammy-${dailySeries[index]?.date || index}`}
                      className="daily-dot sammy"
                      cx={point.x}
                      cy={point.y}
                      rx={dotRx}
                      ry={dotRy}
                    />
                  ))}
                  {hoverData && (
                    <g className="daily-hover">
                      <line className="daily-hover-line" x1={hoverLineX} y1="0" x2={hoverLineX} y2="100" />
                      {hasChartSize && hoverDavid && (
                        <ellipse className="daily-hover-dot david" cx={hoverDavid.x} cy={hoverDavid.y} rx={hoverDotRx} ry={hoverDotRy} />
                      )}
                      {hasChartSize && hoverSammy && (
                        <ellipse className="daily-hover-dot sammy" cx={hoverSammy.x} cy={hoverSammy.y} rx={hoverDotRx} ry={hoverDotRy} />
                      )}
                    </g>
                  )}
                </svg>
                {hoverData && (
                  <div className="daily-hover-tooltip" style={{ left: `${tooltipX}%`, top: `${tooltipY}%` }}>
                    <div className="daily-hover-date">{formatDayLabel(hoverData.date)}</div>
                    <div className="daily-hover-row david">
                      <span className="daily-hover-swatch david" />
                      David: {hoverData.david}
                    </div>
                    <div className="daily-hover-row sammy">
                      <span className="daily-hover-swatch sammy" />
                      Sammy: {hoverData.sammy}
                    </div>
                  </div>
                )}
                </div>
              </div>
              <div className="daily-axis">
                <span>{dailySeries[0] ? formatDayLabel(dailySeries[0].date) : ''}</span>
                <span>{dailySeries.length ? formatDayLabel(dailySeries[dailySeries.length - 1].date) : ''}</span>
              </div>
              <div className="chart-legend">
                <div className="legend-item"><div className="legend-color david" /><span className="legend-label">David</span></div>
                <div className="legend-item"><div className="legend-color sammy" /><span className="legend-label">Sammy</span></div>
              </div>
            </div>

            {Object.keys(overallStats.byCategory).length > 0 && (
              <div className="section-block">
                <div className="section-title">Completed by Category</div>
                <div className="category-grid">
                  {Object.entries(overallStats.byCategory).map(([catId, data]) => {
                    const category = categories.find(c => c.id === catId);
                    return (
                      <div key={`overall-${catId}`} className="category-stat" style={{ '--cat-color': category?.color || '#9CA3AF' }}>
                        <div className="category-stat-header">
                          <span>{category?.icon || '#'}</span>
                          <span className="category-stat-name">{category?.name || 'Uncategorized'}</span>
                        </div>
                        <div className="category-stat-value">
                          <span className="category-stat-stars">{data.stars}</span>
                          <span className="category-stat-star-icon">*</span>
                          <span className="category-stat-count">({data.count} tasks)</span>
                        </div>
                      </div>
                    );
                  })}
                </div>
              </div>
            )}
          </CollapsibleSection>

          {users.map(user => {
            const userStats = stats.byUser[user] || { completedTasks: 0, completedStars: 0, pendingTasks: 0, pendingStars: 0, byCategory: {}, firstFinishCount: 0, firstPriorityCount: 0 };
            const achievements = achievementsByUser[user] || [];
            const earnedCount = achievements.filter(item => item.earned).length;
            const label = user.charAt(0).toUpperCase() + user.slice(1);
            return (
              <CollapsibleSection
                key={`${user}-section`}
                title={`${label} Stats`}
                subtitle={`${userStats.completedTasks} done | ${userStats.completedStars} stars`}
                className={`person-section ${user}`}
                badge={<SparklesIcon />}
                badgeClass={user}
              >
                <div className="section-block">
                  <div className="stats-grid">
                    <div className={`stat-card ${user}`}>
                      <div className="stat-label">Tasks Done</div>
                      <div className="stat-value" style={{ color: user === 'david' ? '#2563eb' : '#db2777' }}>{userStats.completedTasks}</div>
                    </div>
                    <div className={`stat-card ${user}`}>
                      <div className="stat-label">Stars Earned</div>
                      <div className="stat-value" style={{ color: '#f59e0b' }}>{userStats.completedStars}</div>
                    </div>
                    <div className={`stat-card ${user}`}>
                      <div className="stat-label">Pending</div>
                      <div className="stat-value" style={{ color: '#6b7280' }}>{userStats.pendingTasks}</div>
                    </div>
                    <div className={`stat-card ${user}`}>
                      <div className="stat-label">Pending Stars</div>
                      <div className="stat-value" style={{ color: '#9ca3af' }}>{userStats.pendingStars}</div>
                    </div>
                    <div className={`stat-card ${user}`}>
                      <div className="stat-label">First Finishes</div>
                      <div className="stat-value" style={{ color: '#10b981' }}>{userStats.firstFinishCount}</div>
                    </div>
                    <div className={`stat-card ${user}`}>
                      <div className="stat-label">First 5-star</div>
                      <div className="stat-value" style={{ color: '#f97316' }}>{userStats.firstPriorityCount}</div>
                    </div>
                  </div>
                </div>

                {Object.keys(userStats.byCategory).length > 0 && (
                  <div className="section-block">
                    <div className="section-title">{label} by Category</div>
                    <div className="category-grid">
                      {Object.entries(userStats.byCategory).map(([catId, data]) => {
                        const category = categories.find(c => c.id === catId);
                        return (
                          <div key={`${user}-${catId}`} className="category-stat" style={{ '--cat-color': category?.color || '#9CA3AF' }}>
                            <div className="category-stat-header">
                              <span>{category?.icon || '#'}</span>
                              <span className="category-stat-name">{category?.name || 'Uncategorized'}</span>
                            </div>
                            <div className="category-stat-value">
                              <span className="category-stat-stars">{data.stars}</span>
                              <span className="category-stat-star-icon">*</span>
                              <span className="category-stat-count">({data.count} tasks)</span>
                            </div>
                          </div>
                        );
                      })}
                    </div>
                  </div>
                )}

                <div className="section-block">
                  <div className="achievements-header">
                    <h3 className="card-title">{label} Achievements</h3>
                    <div className="achievements-count">{earnedCount}/{achievements.length} unlocked</div>
                  </div>
                  <div className="achievements-grid">
                    {achievements.map((item) => (
                      <div key={`${user}-${item.id}`} className={`achievement-card ${item.earned ? 'earned' : ''}`}>
                        <div className="achievement-icon">{item.icon}</div>
                        <div>
                          <div className="achievement-title">{item.title}</div>
                          <div className="achievement-desc">{item.description}</div>
                          <div className="achievement-progress">{item.earned ? 'Unlocked' : item.progress}</div>
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              </CollapsibleSection>
            );
          })}
        </div>
      );
    };

    // Toast
    const Toast = ({ show, message, onUndo, onClose }) => {
      useEffect(() => { if (show) { const t = setTimeout(onClose, 5000); return () => clearTimeout(t); } }, [show, onClose]);
      if (!show) return null;
      return (
        <div className="toast animate-toast-in">
          <span className="toast-message">{message}</span>
          <Tooltip text="Restore task">
            <button onClick={onUndo} className="toast-undo">Undo</button>
          </Tooltip>
        </div>
      );
    };

    const CompletionPopup = ({ data, onClose }) => {
      useEffect(() => {
        if (!data) return;
        const duration = data.priority >= PRIORITY_MAX ? 2400 : data.priority >= 4 ? 1700 : 1200;
        const timer = setTimeout(onClose, duration);
        return () => clearTimeout(timer);
      }, [data, onClose]);

      if (!data) return null;
      const level = data.priority >= PRIORITY_MAX ? 'high' : data.priority >= 4 ? 'mid' : 'low';
      return (
        <div className={`completion-popup ${level}`}>
          <div className="completion-title">Task completed</div>
          <div className="completion-task">{data.title || 'Task'}</div>
          <div className="completion-meta">Priority {data.priority}</div>
        </div>
      );
    };

    const StreakPopup = ({ data, onClose }) => {
      useEffect(() => {
        if (!data) return;
        const timer = setTimeout(onClose, 3200);
        return () => clearTimeout(timer);
      }, [data, onClose]);

      if (!data) return null;
      const userLabel = data.user ? data.user.charAt(0).toUpperCase() + data.user.slice(1) : 'Team';
      const currentLabel = data.current === 1 ? 'day' : 'days';
      const longestLabel = data.longest === 1 ? 'day' : 'days';
      const level = data.user === 'david' ? 'david' : data.user === 'sammy' ? 'sammy' : '';
      return (
        <div className={`streak-popup ${level}`}>
          <div className="streak-popup-title">Streak continued!</div>
          <div className="streak-popup-count">{data.current} {currentLabel}</div>
          <div className="streak-popup-meta">{userLabel} priority 5 streak • Longest {data.longest} {longestLabel}</div>
        </div>
      );
    };

    const Fireworks = ({ trigger, intensity = 1 }) => {
      const canvasRef = useRef(null);
      const animationRef = useRef(null);

      useEffect(() => {
        if (!trigger) return;
        const canvas = canvasRef.current;
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        let width = canvas.width = window.innerWidth;
        let height = canvas.height = window.innerHeight;
        const particles = [];
        const colors = ['#f97316', '#facc15', '#60a5fa', '#34d399', '#f472b6'];
        const gravity = 0.05;
        const scaledIntensity = Math.max(0.6, Math.min(intensity, 2));

        const resize = () => {
          width = canvas.width = window.innerWidth;
          height = canvas.height = window.innerHeight;
        };
        window.addEventListener('resize', resize);

        const createBurst = (x, y, count, power) => {
          for (let i = 0; i < count; i += 1) {
            const angle = (Math.PI * 2 * i) / count + (Math.random() - 0.5) * 0.3;
            const speed = power * (0.6 + Math.random() * 0.6);
            const life = 50 + Math.random() * 30;
            particles.push({
              x,
              y,
              vx: Math.cos(angle) * speed,
              vy: Math.sin(angle) * speed,
              life,
              maxLife: life,
              size: 1.5 + Math.random() * 2.5 * scaledIntensity,
              color: colors[Math.floor(Math.random() * colors.length)]
            });
          }
        };

        const burstCount = Math.round(6 * scaledIntensity);
        const particleBase = Math.round(48 * scaledIntensity);
        for (let i = 0; i < burstCount; i += 1) {
          const x = width * (0.2 + Math.random() * 0.6);
          const y = height * (0.15 + Math.random() * 0.4);
          createBurst(x, y, particleBase, (4.5 + Math.random() * 2.5) * scaledIntensity);
        }

        const animate = () => {
          ctx.clearRect(0, 0, width, height);
          ctx.globalCompositeOperation = 'lighter';
          for (let i = particles.length - 1; i >= 0; i -= 1) {
            const p = particles[i];
            p.vx *= 0.98;
            p.vy = p.vy * 0.98 + gravity;
            p.x += p.vx;
            p.y += p.vy;
            p.life -= 1;
            if (p.life <= 0) {
              particles.splice(i, 1);
              continue;
            }
            const alpha = Math.max(p.life / p.maxLife, 0);
            ctx.globalAlpha = alpha;
            ctx.fillStyle = p.color;
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.size, 0, Math.PI * 2);
            ctx.fill();
          }
          ctx.globalAlpha = 1;
          if (particles.length > 0) {
            animationRef.current = requestAnimationFrame(animate);
          }
        };

        animationRef.current = requestAnimationFrame(animate);

        return () => {
          window.removeEventListener('resize', resize);
          if (animationRef.current) {
            cancelAnimationFrame(animationRef.current);
          }
          ctx.clearRect(0, 0, width, height);
          ctx.globalAlpha = 1;
          ctx.globalCompositeOperation = 'source-over';
        };
      }, [trigger, intensity]);

      return <canvas ref={canvasRef} className="fireworks-canvas" />;
    };

    const StreakBadge = ({ streak }) => {
      const current = Number.isFinite(streak?.current) ? Math.max(0, streak.current) : 0;
      const level = getStreakLevel(current);
      const scale = getStreakScale(current);
      const label = current === 1 ? 'day' : 'days';
      return (
        <span
          className={`streak-badge ${level}`}
          style={{ transform: `scale(${scale})` }}
        >
          Streak {current}
        </span>
      );
    };

    const StreaksPanel = () => null;

    const ReminderBanner = ({ count, oldestDays, label }) => {
      if (!count) return null;
      const taskLabel = count === 1 ? 'task' : 'tasks';
      const daysLabel = oldestDays === 1 ? 'day' : 'days';
      return (
        <div className="reminder-banner">
          <div>
            <div className="reminder-text">{label}: {count} high priority {taskLabel} aging</div>
            <div className="reminder-meta">Oldest open for {oldestDays} {daysLabel}</div>
          </div>
          <WarningIcon />
        </div>
      );
    };

    const CompletionHint = () => (
      <div className="completion-hint">
        <strong>Tip:</strong>
        <span>Tick the circle next to a task to complete it. Unassigned tasks need an owner first.</span>
      </div>
    );

    // Main App
    function App() {
      const [tasks, setTasks] = useState([]);
      const [completedTasks, setCompletedTasks] = useState([]);
      const [categories, setCategories] = useState(DEFAULT_CATEGORIES);
      const [categoryRules, setCategoryRules] = useState(() => normalizeCategoryRules(DEFAULT_CATEGORY_RULES, DEFAULT_CATEGORIES));
      const [ownerKeywords, setOwnerKeywords] = useState(() => normalizeOwnerKeywords(DEFAULT_OWNER_KEYWORDS));
      const [lastRecurringCheck, setLastRecurringCheck] = useState(null);
      const [streaks, setStreaks] = useState(DEFAULT_STREAKS);
      const [isHydrated, setIsHydrated] = useState(false);
      const saveTimerRef = useRef(null);

      const [activeView, setActiveView] = useState('board');
      const [currentUser, setCurrentUser] = useState(() => {
        if (typeof window === 'undefined') return 'david';
        try {
          const stored = window.localStorage.getItem('taskTracker.currentUser');
          return stored === 'sammy' ? 'sammy' : 'david';
        } catch (err) {
          return 'david';
        }
      });
      const [draggingTaskId, setDraggingTaskId] = useState(null);
      const [searchTerm, setSearchTerm] = useState('');
      const [categoryFilter, setCategoryFilter] = useState('');
      const [priorityFilter, setPriorityFilter] = useState('');
      const [startDateFilter, setStartDateFilter] = useState('');
      const [completedDateFilter, setCompletedDateFilter] = useState('');
      const [viewMode, setViewMode] = useState('summary');
      const [showTaskModal, setShowTaskModal] = useState(false);
      const [showCategoryModal, setShowCategoryModal] = useState(false);
      const [showSuggestionModal, setShowSuggestionModal] = useState(false);
      const [editingTask, setEditingTask] = useState(null);
      const [toast, setToast] = useState({ show: false, message: '', undoAction: null });
      const [completionPopup, setCompletionPopup] = useState(null);
      const [streakPopup, setStreakPopup] = useState(null);
      const [fireworks, setFireworks] = useState({ id: 0, intensity: 1 });

      useEffect(() => {
        let isActive = true;

        const hydrate = async () => {
          try {
            const data = await loadFromServer();
            if (!isActive) return;
            const loadedTasks = normalizeTaskList(data.tasks);
            const loadedCompleted = normalizeTaskList(data.completedTasks);
            const mergedCategories = mergeCategories(data.categories);
            setTasks(loadedTasks);
            setCompletedTasks(loadedCompleted);
            setCategories(mergedCategories);
            setCategoryRules(normalizeCategoryRules(data.categoryRules ?? DEFAULT_CATEGORY_RULES, mergedCategories));
            setOwnerKeywords(normalizeOwnerKeywords(data.ownerKeywords ?? DEFAULT_OWNER_KEYWORDS));
            setLastRecurringCheck(typeof data.lastRecurringCheck === 'string' ? data.lastRecurringCheck : null);
            setStreaks(normalizeStreaks(data.streaks));
          } catch (err) {
            console.error('Failed to load tasks:', err);
            if (!isActive) return;
            setTasks([]);
            setCompletedTasks([]);
            setCategories(DEFAULT_CATEGORIES);
            setCategoryRules(normalizeCategoryRules(DEFAULT_CATEGORY_RULES, DEFAULT_CATEGORIES));
            setOwnerKeywords(normalizeOwnerKeywords(DEFAULT_OWNER_KEYWORDS));
            setLastRecurringCheck(null);
            setStreaks(DEFAULT_STREAKS);
          } finally {
            if (isActive) setIsHydrated(true);
          }
        };

        hydrate();
        return () => { isActive = false; };
      }, []);

      useEffect(() => {
        if (typeof window === 'undefined') return;
        try {
          window.localStorage.setItem('taskTracker.currentUser', currentUser);
        } catch (err) {
          // Ignore storage errors (private mode, permissions, etc).
        }
      }, [currentUser]);

      useEffect(() => {
        setCategoryRules((prev) => normalizeCategoryRules(prev, categories));
      }, [categories]);

      useEffect(() => {
        if (!isHydrated) return;
        if (saveTimerRef.current) {
          clearTimeout(saveTimerRef.current);
        }
        const payload = { tasks, completedTasks, categories, categoryRules, ownerKeywords, lastRecurringCheck, streaks };
        saveTimerRef.current = setTimeout(() => {
          saveToServer(payload).catch((err) => console.error('Failed to save tasks:', err));
        }, 300);
        return () => {
          if (saveTimerRef.current) {
            clearTimeout(saveTimerRef.current);
          }
        };
      }, [tasks, completedTasks, categories, categoryRules, ownerKeywords, lastRecurringCheck, streaks, isHydrated]);

      useEffect(() => {
        if (!isHydrated) return;
        setStreaks(prev => decayStreaks(prev));
        const interval = setInterval(() => {
          setStreaks(prev => decayStreaks(prev));
        }, 3600000);
        return () => clearInterval(interval);
      }, [isHydrated]);

      // Recurring tasks check
      useEffect(() => {
        if (!isHydrated) return;
        const checkRecurring = () => {
          const todayKey = getDateKey(new Date());
          if (lastRecurringCheck === todayKey) return;

          const activeSeries = new Set(
            tasks
              .map((task) => task.recurrenceId)
              .filter(Boolean)
          );

          const latestCompleted = new Map();
          completedTasks.forEach((task) => {
            const recurring = normalizeRecurring(task.recurring);
            if (!recurring) return;
            const seriesId = task.recurrenceId || task.id;
            if (!seriesId || !task.completedAt) return;
            const completedAt = new Date(task.completedAt);
            if (Number.isNaN(completedAt.getTime())) return;
            const existing = latestCompleted.get(seriesId);
            if (!existing || new Date(existing.completedAt) < completedAt) {
              latestCompleted.set(seriesId, { ...task, recurring, recurrenceId: seriesId });
            }
          });

          const recurringTasks = [];
          latestCompleted.forEach((task) => {
            if (activeSeries.has(task.recurrenceId)) return;
            const nextDate = getNextRecurringDate(task);
            if (!nextDate) return;
            const nextKey = getDateKey(nextDate);
            if (nextKey > todayKey) return;
            const newTask = {
              ...task,
              id: generateId(),
              createdAt: new Date().toISOString(),
              dueDate: nextKey,
              recurring: task.recurring,
              recurrenceId: task.recurrenceId
            };
            delete newTask.completedAt;
            recurringTasks.push(newTask);
          });

          if (recurringTasks.length > 0) {
            setTasks(prev => [...prev, ...recurringTasks]);
          }
          setLastRecurringCheck(todayKey);
        };
        checkRecurring();
        const interval = setInterval(checkRecurring, 60000);
        return () => clearInterval(interval);
      }, [completedTasks, tasks, lastRecurringCheck, isHydrated]);

      const tabs = [
        { id: 'board', label: 'Board', tooltip: 'Open tasks board' },
        { id: 'david', label: 'David', tooltip: "View David's tasks" },
        { id: 'sammy', label: 'Sammy', tooltip: "View Sammy's tasks" },
        { id: 'completed', label: 'Done', tooltip: 'Completed tasks' },
        { id: 'dashboard', label: 'Stats', tooltip: 'View statistics' }
      ];

      const columns = [
        { id: 'unallocated', label: 'Unassigned' },
        { id: 'david', label: 'David' },
        { id: 'sammy', label: 'Sammy' }
      ];

      const sortedTasks = useMemo(() => sortTasksByPriorityAndDate(tasks), [tasks]);

      const filteredTasks = useMemo(() => {
        const search = searchTerm.trim().toLowerCase();
        return sortedTasks.filter(task => {
          if (categoryFilter) {
            if (categoryFilter === '__none') {
              if (task.category) return false;
            } else if (task.category !== categoryFilter) {
              return false;
            }
          }
          if (priorityFilter && String(task.priority) !== priorityFilter) return false;
          if (startDateFilter) {
            if (!task.createdAt) return false;
            if (getDateKey(task.createdAt) < startDateFilter) return false;
          }
          if (completedDateFilter) {
            if (!task.completedAt) return false;
            if (getDateKey(task.completedAt) > completedDateFilter) return false;
          }
          if (search) {
            const haystack = `${task.title || ''} ${task.description || ''}`.toLowerCase();
            if (!haystack.includes(search)) return false;
          }
          return true;
        });
      }, [sortedTasks, searchTerm, categoryFilter, priorityFilter, startDateFilter, completedDateFilter]);

      const filteredCompletedTasks = useMemo(() => {
        const search = searchTerm.trim().toLowerCase();
        return completedTasks.filter(task => {
          if (categoryFilter) {
            if (categoryFilter === '__none') {
              if (task.category) return false;
            } else if (task.category !== categoryFilter) {
              return false;
            }
          }
          if (priorityFilter && String(task.priority) !== priorityFilter) return false;
          if (startDateFilter) {
            if (!task.createdAt) return false;
            if (getDateKey(task.createdAt) < startDateFilter) return false;
          }
          if (completedDateFilter) {
            if (!task.completedAt) return false;
            if (getDateKey(task.completedAt) > completedDateFilter) return false;
          }
          if (search) {
            const haystack = `${task.title || ''} ${task.description || ''}`.toLowerCase();
            if (!haystack.includes(search)) return false;
          }
          return true;
        });
      }, [completedTasks, searchTerm, categoryFilter, priorityFilter, startDateFilter, completedDateFilter]);

      const personView = ['david', 'sammy'].includes(activeView) ? activeView : null;
      const personTotalTasks = useMemo(() => {
        if (!personView) return 0;
        return tasks.filter(task => task.assignedTo === personView).length;
      }, [tasks, personView]);
      const filteredPersonTasks = useMemo(() => {
        if (!personView) return [];
        return sortTasksByPriorityAndDate(
          filteredTasks.filter(task => task.assignedTo === personView)
        );
      }, [filteredTasks, personView]);

      const hasFilters = Boolean(
        searchTerm.trim() ||
        categoryFilter ||
        priorityFilter ||
        startDateFilter ||
        completedDateFilter
      );
      const filterTotals = personView
        ? { total: personTotalTasks, filtered: filteredPersonTasks.length }
        : activeView === 'completed'
          ? { total: completedTasks.length, filtered: filteredCompletedTasks.length }
          : { total: tasks.length, filtered: filteredTasks.length };

      const staleHighPriorityTasks = useMemo(
        () => tasks.filter(task => task.priority === PRIORITY_MAX && getDaysSince(task.createdAt) >= STALE_HIGH_PRIORITY_DAYS),
        [tasks]
      );
      const staleHighPriorityOldest = useMemo(
        () => staleHighPriorityTasks.reduce((max, task) => Math.max(max, getDaysSince(task.createdAt)), 0),
        [staleHighPriorityTasks]
      );
      const staleHighPriorityForPerson = useMemo(
        () => (personView ? staleHighPriorityTasks.filter(task => task.assignedTo === personView) : []),
        [staleHighPriorityTasks, personView]
      );
      const staleHighPriorityPersonOldest = useMemo(
        () => staleHighPriorityForPerson.reduce((max, task) => Math.max(max, getDaysSince(task.createdAt)), 0),
        [staleHighPriorityForPerson]
      );

      const tasksByAssignee = useMemo(() => {
        const grouped = { unallocated: [], david: [], sammy: [] };
        filteredTasks.forEach((task) => {
          const key = grouped[task.assignedTo] ? task.assignedTo : 'unallocated';
          grouped[key].push(task);
        });
        Object.keys(grouped).forEach((key) => {
          grouped[key] = sortTasksByPriorityAndDate(grouped[key]);
        });
        return grouped;
      }, [filteredTasks]);

      const taskLookup = useMemo(() => {
        const map = new Map();
        tasks.forEach((task) => map.set(task.id, task));
        completedTasks.forEach((task) => map.set(task.id, task));
        return map;
      }, [tasks, completedTasks]);

      const allTasks = useMemo(() => [...tasks, ...completedTasks], [tasks, completedTasks]);
      const ownerModel = useMemo(() => buildOwnerModel(allTasks), [allTasks]);

      const handleAddTask = (taskData) => {
        const newTask = normalizeTask({ ...taskData, createdBy: currentUser, editHistory: [] }) || {
          ...taskData,
          createdBy: currentUser,
          editHistory: [],
          dependsOn: [],
          linkedTo: []
        };
        setTasks(prev => [...prev, newTask]);
      };
      const handleSaveTask = (taskData) => {
        if (editingTask) {
          setTasks(prev => prev.map(t => {
            if (t.id !== taskData.id) return t;
            const baseTask = normalizeTask(t) || t;
            const { editHistory, createdBy, ...updates } = taskData;
            const recurring = normalizeRecurring(updates.recurring);
            const recurrenceId = recurring
              ? (updates.recurrenceId || baseTask.recurrenceId || baseTask.id)
              : (updates.recurrenceId || baseTask.recurrenceId || null);
            const normalizedUpdates = {
              ...updates,
              recurring,
              recurrenceId,
              createdBy: baseTask.createdBy || currentUser
            };
            return applyTaskUpdate(baseTask, normalizedUpdates, currentUser, 'edit');
          }));
        } else {
          const newTask = normalizeTask({ ...taskData, createdBy: currentUser, editHistory: [] }) || {
            ...taskData,
            createdBy: currentUser,
            editHistory: [],
            dependsOn: [],
            linkedTo: []
          };
          setTasks(prev => [...prev, newTask]);
        }
        setEditingTask(null);
      };
      const handleCompleteTask = (taskId) => {
        const task = tasks.find(t => t.id === taskId);
        if (!task || task.assignedTo === 'unallocated') return;
        const completionTime = new Date();
        const completedTask = { ...task, completedAt: completionTime.toISOString() };
        setTasks(prev => prev.filter(t => t.id !== taskId));
        setCompletedTasks(prev => [completedTask, ...prev]);
        let isStreakContinuation = false;
        if (task.priority === PRIORITY_MAX && ['david', 'sammy'].includes(task.assignedTo)) {
          const dateKey = getDateKey(completionTime);
          const prevStreak = streaks?.[task.assignedTo] || { current: 0, longest: 0, lastDate: null };
          const yesterday = new Date(dateKey);
          yesterday.setDate(yesterday.getDate() - 1);
          const yesterdayKey = getDateKey(yesterday);
          isStreakContinuation = prevStreak.lastDate === yesterdayKey;
          const nextStreaks = updatePriorityStreaks(streaks, task.assignedTo, dateKey);
          setStreaks(nextStreaks);
          const nextStreak = nextStreaks[task.assignedTo];
          if (isStreakContinuation && nextStreak) {
            setStreakPopup({
              id: Date.now(),
              user: task.assignedTo,
              current: nextStreak.current,
              longest: nextStreak.longest
            });
          }
        }
        if (task.priority === PRIORITY_MAX) {
          setFireworks({ id: Date.now(), intensity: isStreakContinuation ? 1.8 : 1.2 });
        }
        setCompletionPopup({ id: Date.now(), title: task.title, priority: task.priority });
        setToast({ show: true, message: 'Task completed. Undo if needed.', undoAction: () => { setCompletedTasks(prev => prev.filter(t => t.id !== taskId)); setTasks(prev => [...prev, task]); } });
      };
      const handleRestoreTask = (taskId) => {
        const task = completedTasks.find(t => t.id === taskId);
        if (!task) return;
        const restoredTask = { ...task }; delete restoredTask.completedAt;
        setCompletedTasks(prev => prev.filter(t => t.id !== taskId));
        setTasks(prev => [...prev, restoredTask]);
      };
      const handleAssignTask = (taskId, newList) => {
        setTasks(prev => prev.map(t => {
          if (t.id !== taskId) return t;
          const baseTask = normalizeTask(t) || t;
          if (baseTask.assignedTo === newList) return baseTask;
          return applyTaskUpdate(baseTask, { assignedTo: newList }, currentUser, 'assign');
        }));
      };
      const handleDropTask = (taskId, newList) => {
        const task = tasks.find(t => t.id === taskId);
        if (!task || task.assignedTo === newList) return;
        handleAssignTask(taskId, newList);
        setDraggingTaskId(null);
      };
      const handleDeleteTask = (taskId) => {
        const task = tasks.find(t => t.id === taskId);
        const snapshotReferences = (list) => list
          .map(item => normalizeTask(item))
          .filter(item => item && (item.dependsOn.includes(taskId) || item.linkedTo.includes(taskId)))
          .map(item => ({ id: item.id, dependsOn: item.dependsOn, linkedTo: item.linkedTo }));
        const referenceSnapshot = snapshotReferences(tasks);
        const completedReferenceSnapshot = snapshotReferences(completedTasks);

        const removeReferences = (list) => list.map(item => {
          const baseTask = normalizeTask(item) || item;
          const dependsOn = Array.isArray(baseTask.dependsOn) ? baseTask.dependsOn : [];
          const linkedTo = Array.isArray(baseTask.linkedTo) ? baseTask.linkedTo : [];
          const nextDependsOn = dependsOn.filter(id => id !== taskId);
          const nextLinkedTo = linkedTo.filter(id => id !== taskId);
          if (arraysEqual(dependsOn, nextDependsOn) && arraysEqual(linkedTo, nextLinkedTo)) {
            return baseTask;
          }
          return applyTaskUpdate(baseTask, { dependsOn: nextDependsOn, linkedTo: nextLinkedTo }, currentUser, 'unlink');
        });

        setTasks(prev => removeReferences(prev.filter(t => t.id !== taskId)));
        setCompletedTasks(prev => removeReferences(prev));
        setToast({
          show: true,
          message: 'Task deleted',
          undoAction: () => {
            setTasks(prev => {
              const restored = prev.some(t => t.id === task.id) ? prev : [...prev, task];
              return restored.map(item => {
                const snapshot = referenceSnapshot.find(ref => ref.id === item.id);
                return snapshot ? { ...item, dependsOn: snapshot.dependsOn, linkedTo: snapshot.linkedTo } : item;
              });
            });
            setCompletedTasks(prev => prev.map(item => {
              const snapshot = completedReferenceSnapshot.find(ref => ref.id === item.id);
              return snapshot ? { ...item, dependsOn: snapshot.dependsOn, linkedTo: snapshot.linkedTo } : item;
            }));
          }
        });
      };
      const handleEditTask = (task) => { setEditingTask(task); setShowTaskModal(true); };
      const handleDragStart = (taskId) => setDraggingTaskId(taskId);
      const handleDragEnd = () => setDraggingTaskId(null);

      return (
        <>
          <header className="header">
            <div className="header-inner">
              <div className="header-top">
                <div className="logo">
                  <Tooltip text="Task Tracker v2">
                    <div className="logo-icon"><SparklesIcon /></div>
                  </Tooltip>
                  <div className="logo-text">
                    <h1>Task Tracker</h1>
                    <p>David & Sammy</p>
                  </div>
                </div>
                <div className="header-actions">
                  <div className="view-toggle">
                    <Tooltip text="Compact view">
                      <button onClick={() => setViewMode('summary')} className={`view-btn ${viewMode === 'summary' ? 'active' : ''}`}>▤</button>
                    </Tooltip>
                    <Tooltip text="Detailed view">
                      <button onClick={() => setViewMode('detail')} className={`view-btn ${viewMode === 'detail' ? 'active' : ''}`}>☰</button>
                    </Tooltip>
                  </div>
                  <Tooltip text="Used to record who created and edited tasks">
                    <div className="user-toggle">
                      <span className="user-label">Active user</span>
                      <div className="user-switch">
                        <button onClick={() => setCurrentUser('david')} className={`user-btn user-david ${currentUser === 'david' ? 'active' : ''}`}>David</button>
                        <button onClick={() => setCurrentUser('sammy')} className={`user-btn user-sammy ${currentUser === 'sammy' ? 'active' : ''}`}>Sammy</button>
                      </div>
                    </div>
                  </Tooltip>
                  <div className="header-action-group">
                    <Tooltip text="Manage categories">
                      <button onClick={() => setShowCategoryModal(true)} className="icon-btn"><TagIcon /></button>
                    </Tooltip>
                    <Tooltip text="Edit suggestion rules">
                      <button onClick={() => setShowSuggestionModal(true)} className="icon-btn"><SparklesIcon /></button>
                    </Tooltip>
                    <Tooltip text="Create new task">
                      <button onClick={() => { setEditingTask(null); setShowTaskModal(true); }} className="new-task-btn">
                        <PlusIcon /> <span>New Task</span>
                      </button>
                    </Tooltip>
                  </div>
                </div>
              </div>
              <nav className="tabs">
                {tabs.map(tab => (
                  <Tooltip key={tab.id} text={tab.tooltip}>
                    <button onClick={() => setActiveView(tab.id)} className={`tab ${activeView === tab.id ? 'active' : ''}`}>
                      <span>{tab.label}</span>
                      {tab.id === 'completed' && completedTasks.length > 0 && (
                        <span className="tab-count">{completedTasks.length}</span>
                      )}
                    </button>
                  </Tooltip>
                ))}
              </nav>
            </div>
          </header>

          <main className="main">
            <div className="content">
              {activeView === 'board' && (
                <>
                  <QuickAddBar onAdd={handleAddTask} categories={categories} ownerModel={ownerModel} categoryRules={categoryRules} ownerKeywords={ownerKeywords} />
                  <TaskFilters
                    categories={categories}
                    searchTerm={searchTerm}
                    categoryFilter={categoryFilter}
                    priorityFilter={priorityFilter}
                    startDateFilter={startDateFilter}
                    completedDateFilter={completedDateFilter}
                    onSearchChange={setSearchTerm}
                    onCategoryChange={setCategoryFilter}
                    onPriorityChange={setPriorityFilter}
                    onStartDateChange={setStartDateFilter}
                    onCompletedDateChange={setCompletedDateFilter}
                    onClear={() => { setSearchTerm(''); setCategoryFilter(''); setPriorityFilter(''); setStartDateFilter(''); setCompletedDateFilter(''); }}
                    totalCount={filterTotals.total}
                    filteredCount={filterTotals.filtered}
                  />
                  {staleHighPriorityTasks.length > 0 && (
                    <ReminderBanner
                      count={staleHighPriorityTasks.length}
                      oldestDays={staleHighPriorityOldest}
                      label="Reminder"
                    />
                  )}
                  <StreaksPanel streaks={streaks} />
                  <div className="board">
                    {columns.map(column => (
                      <TaskColumn
                        key={column.id}
                        column={column}
                        tasks={tasksByAssignee[column.id] || []}
                        categories={categories}
                        onComplete={handleCompleteTask}
                        onAssign={handleAssignTask}
                        onEdit={handleEditTask}
                        onDelete={handleDeleteTask}
                        viewMode={viewMode}
                        onDropTask={handleDropTask}
                        draggingTaskId={draggingTaskId}
                        onDragStart={handleDragStart}
                        onDragEnd={handleDragEnd}
                        taskLookup={taskLookup}
                        hasFilters={hasFilters}
                        streaks={streaks}
                      />
                    ))}
                  </div>
                </>
              )}

              {personView && (
                <>
                  <QuickAddBar onAdd={handleAddTask} categories={categories} ownerModel={ownerModel} categoryRules={categoryRules} ownerKeywords={ownerKeywords} defaultAssignedTo={personView} />
                  <TaskFilters
                    categories={categories}
                    searchTerm={searchTerm}
                    categoryFilter={categoryFilter}
                    priorityFilter={priorityFilter}
                    startDateFilter={startDateFilter}
                    completedDateFilter={completedDateFilter}
                    onSearchChange={setSearchTerm}
                    onCategoryChange={setCategoryFilter}
                    onPriorityChange={setPriorityFilter}
                    onStartDateChange={setStartDateFilter}
                    onCompletedDateChange={setCompletedDateFilter}
                    onClear={() => { setSearchTerm(''); setCategoryFilter(''); setPriorityFilter(''); setStartDateFilter(''); setCompletedDateFilter(''); }}
                    totalCount={filterTotals.total}
                    filteredCount={filterTotals.filtered}
                  />
                  <CompletionHint />
                  {staleHighPriorityForPerson.length > 0 && (
                    <ReminderBanner
                      count={staleHighPriorityForPerson.length}
                      oldestDays={staleHighPriorityPersonOldest}
                      label={`${personView.charAt(0).toUpperCase() + personView.slice(1)} reminder`}
                    />
                  )}
                  <StreaksPanel streaks={streaks} />
                  {filteredPersonTasks.length === 0 ? (
                    hasFilters ? (
                      <div className="list-empty">No matching tasks</div>
                    ) : (
                      <EmptyState type={personView} onAddTask={() => { setEditingTask(null); setShowTaskModal(true); }} />
                    )
                  ) : (
                    <div className="list-view">
                      {filteredPersonTasks.map(task => (
                        <TaskCard
                          key={task.id}
                          task={task}
                          categories={categories}
                          onComplete={handleCompleteTask}
                          onAssign={handleAssignTask}
                          onEdit={handleEditTask}
                          onDelete={handleDeleteTask}
                          viewMode={viewMode}
                          onDragStart={handleDragStart}
                          onDragEnd={handleDragEnd}
                          isDragging={draggingTaskId === task.id}
                          taskLookup={taskLookup}
                        />
                      ))}
                    </div>
                  )}
                </>
              )}

              {activeView === 'dashboard' ? (
                <Dashboard tasks={tasks} completedTasks={completedTasks} categories={categories} streaks={streaks} />
              ) : activeView === 'completed' ? (
                <>
                  <TaskFilters
                    categories={categories}
                    searchTerm={searchTerm}
                    categoryFilter={categoryFilter}
                    priorityFilter={priorityFilter}
                    startDateFilter={startDateFilter}
                    completedDateFilter={completedDateFilter}
                    onSearchChange={setSearchTerm}
                    onCategoryChange={setCategoryFilter}
                    onPriorityChange={setPriorityFilter}
                    onStartDateChange={setStartDateFilter}
                    onCompletedDateChange={setCompletedDateFilter}
                    onClear={() => { setSearchTerm(''); setCategoryFilter(''); setPriorityFilter(''); setStartDateFilter(''); setCompletedDateFilter(''); }}
                    totalCount={filterTotals.total}
                    filteredCount={filterTotals.filtered}
                  />
                  {completedTasks.length === 0 ? (
                    <EmptyState type="completed" />
                  ) : filteredCompletedTasks.length === 0 ? (
                    <div className="list-empty">No matching tasks</div>
                  ) : (
                    filteredCompletedTasks.map(task => (
                      <CompletedTaskCard key={task.id} task={task} categories={categories} onRestore={handleRestoreTask} />
                    ))
                  )}
                </>
              ) : null}
            </div>
          </main>

          <TaskModal isOpen={showTaskModal} onClose={() => { setShowTaskModal(false); setEditingTask(null); }} onSave={handleSaveTask} onDelete={handleDeleteTask} task={editingTask} categories={categories} allTasks={allTasks} ownerModel={ownerModel} categoryRules={categoryRules} ownerKeywords={ownerKeywords} />
          <CategoryModal isOpen={showCategoryModal} onClose={() => setShowCategoryModal(false)} categories={categories} onSave={setCategories} />
          <SuggestionModal
            isOpen={showSuggestionModal}
            onClose={() => setShowSuggestionModal(false)}
            categories={categories}
            categoryRules={categoryRules}
            ownerKeywords={ownerKeywords}
            completedTasks={completedTasks}
            onSave={({ categoryRules: nextCategoryRules, ownerKeywords: nextOwnerKeywords }) => {
              setCategoryRules(nextCategoryRules);
              setOwnerKeywords(nextOwnerKeywords);
            }}
          />
          <Fireworks trigger={fireworks.id} intensity={fireworks.intensity} />
          <StreakPopup data={streakPopup} onClose={() => setStreakPopup(null)} />
          <CompletionPopup data={completionPopup} onClose={() => setCompletionPopup(null)} />
          <Toast show={toast.show} message={toast.message}
            onUndo={() => { toast.undoAction?.(); setToast({ show: false, message: '', undoAction: null }); }}
            onClose={() => setToast({ show: false, message: '', undoAction: null })} />
        </>
      );
    }

    ReactDOM.createRoot(document.getElementById('root')).render(<App />);
  </script>
</body>
</html>








