@extends('layouts.admin')

@section('title', 'Game Activities')

@section('content')
@php
    $gradients = [
        'primary' => '#dbeafe, #bfdbfe',
        'success' => '#d1fae5, #a7f3d0',
        'warning' => '#fef3c7, #fde68a',
        'danger'  => '#fee2e2, #fecaca',
    ];

    $gameStatCards = [
        ['stat-game-players',     'Game Players',      'fa-gamepad',         'primary'],
        ['stat-game-missions',    'Missions Done',     'fa-flag-checkered',  'success'],
        ['stat-game-hours',       'Game Hours',        'fa-clock',           'warning'],
        ['stat-game-avg-session', 'Avg Session (min)', 'fa-hourglass-half',  'danger'],
        ['stat-game-moon',        'Moon Descents',     'fa-moon',            'warning'],
        ['stat-game-sessions',    'Game Sessions',     'fa-repeat',          'primary'],
    ];
@endphp

<div class="container-fluid py-2">
    {{-- Page Header --}}
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold mb-0">
                <i class="fas fa-gamepad me-2"></i>Game Activities
            </h4>
            <small class="text-muted">
                Player telemetry from the Space Academy game — sessions, play time, missions and scene activity per device.
            </small>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('admin.user-activities.index') }}" class="btn btn-outline-dark btn-sm d-flex align-items-center">
                <i class="fas fa-arrow-left me-2"></i>Back to User Activities
            </a>
            <button class="btn btn-dark btn-sm d-flex align-items-center" onclick="loadGameReport()">
                <i class="fas fa-sync-alt me-2"></i>Refresh
            </button>
        </div>
    </div>

    {{-- Stat cards --}}
    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-3 mb-4">
        @foreach($gameStatCards as [$id, $label, $icon, $color])
            <div class="col">
                <div class="card border-0 shadow-sm h-100 stat-card">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="stat-icon" style="background: linear-gradient(135deg, {{ $gradients[$color] }});">
                            <i class="fas {{ $icon }} fa-lg text-{{ $color }}"></i>
                        </div>
                        <div class="min-width-0">
                            <div class="stat-label">{{ $label }}</div>
                            <div class="stat-value" id="{{ $id }}">—</div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Top scenes + device table --}}
    <div class="row g-3 mb-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                <div class="card-header bg-white border-0 py-3">
                    <span class="fw-bold"><i class="fas fa-fire me-2 text-danger"></i>Most Time in Scene</span>
                    <small class="text-muted d-block">Cumulative play time per scene</small>
                </div>
                <div class="card-body pt-0" id="topScenesContainer">
                    <div class="text-muted py-4 text-center">Loading…</div>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                <div class="card-header bg-white border-0 py-3">
                    <span class="fw-bold"><i class="fas fa-gamepad me-2 text-dark"></i>Game Sessions by Device</span>
                </div>
                <div class="card-body pt-0">
                    <div class="table-responsive" style="max-height: 500px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="sticky-top">
                                <tr class="bg-white">
                                    <th class="th-label">Commander</th>
                                    <th class="th-label">Pilot</th>
                                    <th class="th-label">Location</th>
                                    <th class="th-label">Spaceship</th>
                                    <th class="th-label text-center">Sessions</th>
                                    <th class="th-label text-center">Play Time</th>
                                    <th class="th-label text-center">Missions</th>
                                    <th class="th-label text-center">Last Seen</th>
                                </tr>
                            </thead>
                            <tbody id="gameDevicesTableBody">
                                <tr><td colspan="8" class="text-center text-muted py-4">Loading…</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .th-label { font-size: 0.7rem; letter-spacing: 0.5px; text-transform: uppercase; color: #6c757d; }

    .stat-card { border-radius: 12px; }
    .stat-card .card-body { min-height: 84px; }
    .stat-icon {
        width: 48px; height: 48px; border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        flex-shrink: 0; position: relative;
    }
    .stat-label {
        position: relative;
        font-size: 0.65rem; letter-spacing: 0.5px; text-transform: uppercase;
        color: #6c757d; line-height: 1.25;
    }
    .stat-value {
        position: relative;
        font-weight: 700; font-size: 1.25rem; line-height: 1.3; min-height: 1.6rem;
    }

    .sticky-top th {
        position: sticky; top: 0; background: #fff; z-index: 10;
        box-shadow: inset 0 -1px 0 #dee2e6;
    }
    .table > :not(caption) > * > * { padding: 0.75rem 0.6rem; vertical-align: middle; }
    .activity-cell { font-variant-numeric: tabular-nums; font-weight: 500; }
    .score-pill {
        background: #000; color: #fff; padding: 4px 12px;
        border-radius: 12px; font-weight: 600; font-size: 0.8rem; display: inline-block;
    }
    .table-hover tbody tr:hover { background-color: #f8f9fa; }
    .min-width-0 { min-width: 0; }

    [data-bs-theme="dark"] .sticky-top th { background: #0a0a0a; color: #aaa; }
    [data-bs-theme="dark"] .table-hover tbody tr:hover { background-color: #1a1a1a; }
    [data-bs-theme="dark"] .score-pill { background: #fff; color: #000; }

    @keyframes skeleton-pulse { 0% { opacity: .55; } 50% { opacity: 1; } 100% { opacity: .55; } }
    .skeleton-box {
        display: block;
        background: linear-gradient(90deg, #eceff1 25%, #f5f6f8 37%, #eceff1 63%);
        background-size: 400% 100%;
        border-radius: 6px;
        animation: skeleton-pulse 1.5s infinite ease-in-out;
    }
    [data-bs-theme="dark"] .skeleton-box {
        background: linear-gradient(90deg, #1a1a1a 25%, #2a2a2a 37%, #1a1a1a 63%);
        background-size: 400% 100%;
    }

    .stat-card.is-loading .stat-label,
    .stat-card.is-loading .stat-value,
    .stat-card.is-loading .stat-icon > i { visibility: hidden; }

    .stat-card.is-loading .stat-label::after,
    .stat-card.is-loading .stat-value::after,
    .stat-card.is-loading .stat-icon::after {
        content: '';
        position: absolute; left: 0; top: 50%; transform: translateY(-50%);
        visibility: visible;
        border-radius: 6px;
        background: linear-gradient(90deg, #eceff1 25%, #f5f6f8 37%, #eceff1 63%);
        background-size: 400% 100%;
        animation: skeleton-pulse 1.5s infinite ease-in-out;
    }
    .stat-card.is-loading .stat-label::after { width: 80px; height: 10px; }
    .stat-card.is-loading .stat-value::after { width: 48px; height: 20px; }
    .stat-card.is-loading .stat-icon { background: transparent !important; }
    .stat-card.is-loading .stat-icon::after { width: 100%; height: 100%; border-radius: 12px; }

    [data-bs-theme="dark"] .stat-card.is-loading .stat-label::after,
    [data-bs-theme="dark"] .stat-card.is-loading .stat-value::after,
    [data-bs-theme="dark"] .stat-card.is-loading .stat-icon::after {
        background: linear-gradient(90deg, #1a1a1a 25%, #2a2a2a 37%, #1a1a1a 63%);
        background-size: 400% 100%;
    }
</style>
@endsection

@push('scripts')
<script>
let lastGameData = null;
let currentGameRequest = null;

document.addEventListener('DOMContentLoaded', loadGameReport);

function setStatCardsSkeleton(on) {
    document.querySelectorAll('.stat-card').forEach(card => card.classList.toggle('is-loading', on));
}

async function loadGameReport() {
    const isFirstLoad = !lastGameData;

    if (currentGameRequest) {
        try { currentGameRequest.abort(); } catch (e) {}
    }
    const controller = new AbortController();
    currentGameRequest = controller;

    setStatCardsSkeleton(true);
    if (isFirstLoad) {
        document.getElementById('topScenesContainer').innerHTML =
            '<div class="text-muted py-4 text-center">Loading…</div>';
        document.getElementById('gameDevicesTableBody').innerHTML =
            '<tr><td colspan="8" class="text-center text-muted py-4">Loading…</td></tr>';
    }

    try {
        const res  = await fetch('/admin/api/game-activities/report', {
            headers: { 'Accept': 'application/json' },
            signal: controller.signal,
        });
        const json = await res.json();

        if (!json.success) {
            showToast(json.message || 'Failed to load game report', 'danger');
            return;
        }

        lastGameData = json.data;
        renderGameStats(json.data);
    } catch (e) {
        if (e.name === 'AbortError') return;
        console.error(e);
        showToast('Error loading game report: ' + e.message, 'danger');
    } finally {
        if (currentGameRequest === controller) currentGameRequest = null;
        setStatCardsSkeleton(false);
    }
}

function renderGameStats(data) {
    const g = data.game_stats || {};
    const set = (id, v) => {
        const el = document.getElementById(id);
        if (el) el.textContent = fmt(v ?? 0);
    };
    set('stat-game-players',     g.total_devices);
    set('stat-game-missions',    g.total_missions);
    set('stat-game-hours',       g.total_hours);
    set('stat-game-avg-session', g.avg_session_min);
    set('stat-game-moon',        g.moon_completions);
    set('stat-game-sessions',    g.total_sessions);

    const topEl = document.getElementById('topScenesContainer');
    if (topEl) {
        const scenes = (g.top_scenes || []).slice(0, 4);
        topEl.innerHTML = scenes.length
            ? scenes.map((s, i) => {
                const rankColor = ['#dc3545', '#fd7e14', '#ffc107', '#0d6efd'][i] || '#6c757d';
                return `
                    <div class="d-flex align-items-center gap-3 py-2 ${i < scenes.length - 1 ? 'border-bottom' : ''}">
                        <div class="d-flex align-items-center justify-content-center flex-shrink-0"
                             style="width:32px;height:32px;border-radius:50%;background:${rankColor};color:#fff;font-weight:700;font-size:0.85rem;">
                            ${i + 1}
                        </div>
                        <div class="flex-grow-1 min-width-0">
                            <div class="fw-semibold text-dark text-truncate" title="${escapeHtml(s.title)}">${escapeHtml(s.title)}</div>
                            <div class="text-muted text-truncate" style="font-size: 0.72rem;">${s.enters} entries</div>
                        </div>
                        <div class="text-end flex-shrink-0">
                            <span class="score-pill"><i class="fas fa-clock me-1"></i>${fmt(s.minutes)} min</span>
                        </div>
                    </div>`;
              }).join('')
            : `<p class="text-muted text-center py-4 mb-0">No game data yet.</p>`;
    }

    const tbody = document.getElementById('gameDevicesTableBody');
    if (!tbody) return;
    const devices = g.devices || [];
    if (!devices.length) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center text-muted py-4">No devices found.</td></tr>`;
        return;
    }
    tbody.innerHTML = devices.map(dv => `
        <tr>
            <td>
                <div class="fw-semibold text-dark">${escapeHtml(dv.commander)}</div>
                <div class="text-muted" style="font-size:.7rem;">${escapeHtml((dv.device_id || '').slice(0,12))}…</div>
            </td>
            <td class="text-muted">${escapeHtml(dv.pilot)}</td>
            <td class="text-muted">${escapeHtml(dv.location)}</td>
            <td class="text-muted">${escapeHtml(dv.spaceship)}</td>
            <td class="text-center activity-cell">${dv.sessions}</td>
            <td class="text-center activity-cell">${dv.play_hours}h</td>
            <td class="text-center activity-cell">${dv.missions}</td>
            <td class="text-center text-muted" style="font-size:.78rem;">${formatDate(dv.last_seen)}</td>
        </tr>`).join('');
}

function fmt(n) {
    return new Intl.NumberFormat('en-US').format(n);
}

function formatDate(iso) {
    if (!iso) return '—';
    try {
        const d = new Date(iso);
        if (isNaN(d.getTime())) return '—';
        return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    } catch { return '—'; }
}

function escapeHtml(text) {
    if (text === null || text === undefined) return '';
    const div = document.createElement('div');
    div.textContent = String(text);
    return div.innerHTML;
}

function showToast(message, type = 'info') {
    let container = document.getElementById('toastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toastContainer';
        container.className = 'position-fixed bottom-0 end-0 p-3';
        container.style.zIndex = '9999';
        document.body.appendChild(container);
    }
    const id = 'toast-' + Date.now();
    const bg = type === 'danger' ? 'danger' : type === 'success' ? 'success' : 'dark';
    const icon = type === 'success' ? 'check-circle' : 'exclamation-circle';
    container.insertAdjacentHTML('beforeend', `
        <div id="${id}" class="toast show align-items-center text-white bg-${bg} border-0" role="alert" style="border-radius: 10px;">
            <div class="d-flex">
                <div class="toast-body"><i class="fas fa-${icon} me-2"></i>${escapeHtml(message)}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        </div>`);
    setTimeout(() => document.getElementById(id)?.remove(), 5000);
}
</script>
@endpush
