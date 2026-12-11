<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'CLASS Apparel PH') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800" rel="stylesheet" />
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">

        <!-- Favicon -->
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <link rel="icon" type="image/x-icon" href="/favicon.ico">
        
        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @php $navDemoHide = config('app.demo_hide_nav', false); @endphp
        @stack('styles')
        
        <!-- Custom Styles for Inventory Dropdown -->
        <style>
            /* Native form-control / `<datalist>` popup color fix.
               Chrome themes native popups (datalist suggestions, date pickers,
               etc.) from the document's `color-scheme`. This page never declared
               one, so on machines whose OS/browser is in DARK mode Chrome first
               paints the suggestion popup dark (black bg, white text) and then
               re-themes the surface to light while leaving the text white ->
               white text on a white box (the Brand/Size/Color filter values look
               blank and unreadable). Declaring the scheme as light makes the
               native popup render consistently dark-on-white. */
            :root { color-scheme: light; }
            input[list] { color-scheme: light; }

            /* Legacy Bootstrap-4-style badge variants (removed in Bootstrap 5).
               Without these, `.badge` keeps Bootstrap's default white text and
               renders invisible (white-on-white) e.g. the Username badge in
               User Management. These additive overrides restore visible colors. */
            .badge.badge-light     { background: #eef2f7; color: #334155 !important; }
            .badge.badge-secondary { background: #e2e8f0; color: #475569 !important; }
            .badge.badge-primary   { background: #dbeafe; color: #1e40af !important; }
            .badge.badge-info      { background: #cffafe; color: #155e75 !important; }
            .badge.badge-success   { background: #dcfce7; color: #166534 !important; }
            .badge.badge-warning   { background: #fef3c7; color: #92400e !important; }
            .badge.badge-danger    { background: #fee2e2; color: #b91c1c !important; }
            .badge.badge-dark      { background: #334155; color: #f1f5f9 !important; }
            .badge.badge-pink      { background: #fce7f3; color: #9d174d !important; }
            .badge.badge-purple    { background: #ede9fe; color: #5b21b6 !important; }

            /* Demo mode: visually hides selected sidebar items (see config app.demo_hide_nav) */
            .nav-demo-hidden { display: none !important; }
            .nav-dropdown {
                position: relative;
                cursor: pointer;
                display: flex;
                align-items: center;
                gap: 0.75rem;
                padding: 0.75rem 1.5rem;
                color: #64748b;
                text-decoration: none;
                transition: all 0.2s;
                border-left: 3px solid transparent;
            }
            
            .nav-dropdown:hover {
                background: #f1f5f9;
                color: #2563eb;
                border-left-color: #2563eb;
            }
            
            .nav-dropdown.active {
                background: #eff6ff;
                color: #2563eb;
                border-left-color: #2563eb;
                font-weight: 600;
            }
            
            .nav-dropdown-toggle {
                display: flex;
                align-items: center;
                gap: 0.75rem;
                flex: 1;
                cursor: pointer;
            }
            
            .nav-dropdown i:first-child {
                width: 20px;
                text-align: center;
                font-size: 1.125rem;
                flex-shrink: 0;
            }
            
            /* Ensure dropdown menu is visible even when parent scrolls */
            .nav-dropdown-menu {
                position: absolute;
                z-index: 9999;
            }
            
            .nav-dropdown-arrow {
                margin-left: auto;
                font-size: 0.75rem;
                transition: transform 0.2s;
                flex-shrink: 0;
            }
            
            .nav-dropdown.active .nav-dropdown-arrow {
                transform: rotate(180deg);
            }
            
            .nav-dropdown-menu {
                display: none;
                position: absolute;
                top: calc(100% + 0.25rem);
                left: 0;
                background: white;
                border: 1px solid #e2e8f0;
                border-radius: 0.375rem;
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
                padding: 0.25rem 0;
                z-index: 9999;
                min-width: 220px;
                max-width: 250px;
            }
            
            .nav-dropdown.active .nav-dropdown-menu {
                display: block !important;
                visibility: visible !important;
                opacity: 1 !important;
            }
            
            .nav-dropdown-item {
                display: flex;
                align-items: center;
                padding: 0.5rem 1rem;
                color: #64748b;
                text-decoration: none;
                transition: all 0.2s;
                font-size: 0.875rem;
                gap: 0.5rem;
            }
            
            .nav-dropdown-item:hover {
                background: #f1f5f9;
                color: #2563eb;
            }
            
            .nav-dropdown-item.active {
                background: #eff6ff;
                color: #2563eb;
                font-weight: 500;
            }
            
            .nav-dropdown-item i {
                width: 16px;
                text-align: center;
                font-size: 0.875rem;
                flex-shrink: 0;
            }
            
            .nav-dropdown-item span {
                flex: 1;
            }
            
            /* Mobile responsive */
            @media (max-width: 768px) {
                .nav-dropdown-menu {
                    position: static;
                    box-shadow: none;
                    border: none;
                    border-left: 3px solid #2563eb;
                    margin-left: 2rem;
                    margin-top: 0;
                    margin-bottom: 0.5rem;
                }
            }

            /* Profile pic shape should follow its rounded-square box (2026-09-08) */
            .sidebar-user .user-avatar img {
                border-radius: inherit;
            }

            /* Fix (2026-09-30): sa sidebar, ang pangalan ay nasisikipan/natatakpan ng
               role badge ("X/BOARD MEMBER") dahil flex-row ang .user-info.
               I-stack sila nang patayo para hindi matakpan ang pangalan. */
            .sidebar-user .user-info {
                display: flex;
                flex-direction: column;
                align-items: flex-start;
                justify-content: center;
                gap: 0.4rem;
                flex: 1;
                min-width: 0;
                padding-bottom: 0;
            }
            .sidebar-user .user-name {
                margin-bottom: 0;
                max-width: 100%;
            }
            .sidebar-user .role-badge {
                white-space: nowrap;
            }

            /* Fix (2026-09-11): wide content (e.g. User Management table) overflowing the
               viewport on laptops. Flex children default to min-width:auto, so a wide
               table pushes the whole layout past the screen; body{overflow-x:hidden}
               then makes it unscrollable. min-width:0 lets the inner overflow-x:auto
               containers do the scrolling instead. */
            .main-content,
            .content-area,
            .page-content {
                min-width: 0;
                max-width: 100%;
            }
            .table-responsive {
                width: 100%;
                max-width: 100%;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
        </style>
    </head>
    <body class="app-body">
        <div class="app-container">
            <!-- Sidebar Navigation -->
            <aside class="sidebar" id="sidebar">
                <!-- Logo -->
                <div class="sidebar-header">
                    <a href="{{ route('dashboard') }}" class="sidebar-logo">
                        <div class="logo-icon">
                            <i class="fas fa-tshirt"></i>
                        </div>
                        <span class="logo-text">CLASS Apparel PH</span>
                    </a>
                    <button class="sidebar-toggle" onclick="toggleSidebar()">
                        <i class="fas fa-bars"></i>
                    </button>
                </div>

                <!-- User Profile -->
                <div class="sidebar-user">
                    <div class="user-avatar clickable-avatar" title="Click to change profile picture" onclick="event.stopPropagation(); document.getElementById('avatarInput').click();">
                        @auth
                        @if(Auth::user()->avatar_url)
                        <img src="{{ Auth::user()->avatar_url }}" alt="{{ Auth::user()->name }}">
                        @else
                        {{ strtoupper(substr(Auth::user()->name, 0, 1)) }}
                        @endif
                        @else
                        G
                        @endauth
                    </div>
                    <div class="user-info">
                        <div class="user-name">
                            @auth
                            @if(Auth::user()->isAdmin())
                            <i class="fas fa-crown user-name-icon"></i>
                            @endif
                            {{ Auth::user()->first_name }}
                            @else
                            Guest
                            @endauth
                        </div>
                        <div class="user-role">
                            @auth
                                @if(Auth::user()->position)
                                <span class="role-badge" style="background:rgba(124,58,237,.14);color:#7c3aed;font-weight:700;">{{ Auth::user()->position }}</span>
                                @elseif(Auth::user()->isAdmin())
                                <span class="role-badge admin">Administrator</span>
                                @elseif(Auth::user()->isSalesAgent())
                                <span class="role-badge sales-agent">Sales Agent</span>
                                @elseif(Auth::user()->isSalesRepresentative())
                                <span class="role-badge sales-rep">Sales Representative</span>
                                @elseif(Auth::user()->isStaff())
                                <span class="role-badge staff">Staff</span>
                                @elseif(Auth::user()->isArtist())
                                <span class="role-badge artist">Artist</span>
                                @elseif(Auth::user()->isGa())
                                <span class="role-badge ga">GA/Agent</span>
                                @elseif(Auth::user()->isTrimmerQa())
                                <span class="role-badge ga">Trimmer/QA</span>
                                @elseif(Auth::user()->isCustomer())
                                <span class="role-badge customer">Customer</span>
                                @else
                                <span class="role-badge user">User</span>
                                @endif
                            @else
                            <span class="role-badge user">Guest</span>
                            @endauth
                        </div>
                    </div>
                </div>

                <!-- Navigation Menu -->
                <nav class="sidebar-nav">
                    <!-- Main Navigation -->
                    @if(Auth::user()->isQueueSlideshowOnly())
                    {{-- (2026-12-02, Andrew) Warehouse TV account: slideshow link lang. --}}
                    <div class="nav-section">
                        <div class="nav-section-title">Main</div>
                        <a href="{{ route('production.queue-slideshow', ['per' => 9, 'sec' => 7]) }}" class="nav-item {{ request()->routeIs('production.queue-slideshow*') ? 'active' : '' }}">
                            <i class="fas fa-tv"></i>
                            <span class="nav-text">Production Slideshow</span>
                        </a>
                        <a href="{{ route('production.queue-list') }}" class="nav-item {{ request()->routeIs('production.queue-list') ? 'active' : '' }}">
                            <i class="fas fa-list-ol"></i>
                            <span class="nav-text">Queue List</span>
                        </a>
                    </div>
                    @else                <div class="nav-section">
                        <div class="nav-section-title">Main</div>
                        @php $isBoardMember = str_contains(strtoupper(Auth::user()->position ?? ''), 'BOARD MEMBER'); @endphp
                        @if($isBoardMember)
                        <a href="{{ route('sales.prototype.board') }}" class="nav-item {{ request()->routeIs('sales.prototype.board') ? 'active' : '' }}">
                            <i class="fas fa-crown"></i>
                            <span class="nav-text">Board Member</span>
                        </a>
                        @elseif(!Auth::user()->isQa() && !Auth::user()->isHrAccountantAgent() && !Auth::user()->isExternalGa())
                        <a href="{{ route('dashboard') }}" class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                            <i class="fas fa-tachometer-alt"></i>
                            <span class="nav-text">Dashboard</span>
                        </a>
                        @endif
                        @if(!Auth::user()->isQa())
                        <a href="{{ route('damage.index') }}" class="nav-item {{ request()->routeIs('damage.*') ? 'active' : '' }}">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span class="nav-text">Damage Reports</span>
                            @if(($navCountDamage ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#dc2626;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountDamage }}</span>@endif
                        </a>
                        @endif
                    </div>


                    @auth
                    @if(Auth::user()->isProdManager())
                    <!-- Class Production Manager Navigation -->
                    <div class="nav-section">
                        <div class="nav-section-title">Production</div>
                        <a href="{{ route('production.tracking') }}" class="nav-item {{ request()->routeIs('production.tracking') ? 'active' : '' }}">
                            <i class="fas fa-cogs"></i>
                            <span class="nav-text">Dashboard</span>
                        </a>
                        <a href="{{ route('sales.prototype.kanban') }}" class="nav-item {{ request()->routeIs('sales.prototype.kanban') ? 'active' : '' }}">
                            <i class="fas fa-columns"></i>
                            <span class="nav-text">Kanban Board</span>
                            @if(($navCountKanban ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#2563eb;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountKanban }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.list') }}" class="nav-item {{ request()->routeIs('sales.prototype.list') ? 'active' : '' }}">
                            <i class="fas fa-list"></i>
                            <span class="nav-text">Manager List</span>
                        </a>
                        <a href="{{ route('sales.prototype.ga-order-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.ga-order-list') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-list"></i>
                            <span class="nav-text">GA Job List</span>
                            @if(($navCountGa ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0891b2;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountGa }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.calendar') }}" class="nav-item {{ request()->routeIs('sales.prototype.calendar') ? 'active' : '' }}">
                            <i class="fas fa-calendar-alt"></i>
                            <span class="nav-text">Calendar</span>
                        </a>
                    </div>
                    <!-- Manager Order List shortcuts — same buttons as the Manager List page (Class-scoped).
                         Purely additive: existing items above are untouched. -->
                    <div class="nav-section">
                        <div class="nav-section-title">Manager Order List</div>
                        <a href="{{ route('sales.prototype.set-time-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.set-time-list*') ? 'active' : '' }}">
                            <i class="fas fa-clock"></i>
                            <span class="nav-text">Set Time List</span>
                            @if(($navCountSetTime ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#2563eb;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountSetTime }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.pending-approvals') }}" class="nav-item {{ request()->routeIs('sales.prototype.pending-approvals') ? 'active' : '' }}">
                            <i class="fas fa-hourglass-half"></i>
                            <span class="nav-text">Pending Approval</span>
                            @if(($navCountApproval ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#be185d;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountApproval }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.delays') }}" class="nav-item {{ request()->routeIs('sales.prototype.delays') ? 'active' : '' }}">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span class="nav-text">Delay List</span>
                            @if(($navCountDelay ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#dc3545;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountDelay }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.backjobs') }}" class="nav-item {{ request()->routeIs('sales.prototype.backjobs') ? 'active' : '' }}">
                            <i class="fas fa-tools"></i>
                            <span class="nav-text">Backjob List</span>
                            @if(($navCountBj ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#6d28d9;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountBj }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.production-feedback.list') }}" class="nav-item {{ request()->routeIs('sales.prototype.production-feedback*') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-list"></i>
                            <span class="nav-text">Production Feedback</span>
                            @if(($navCountFeedback ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#d97706;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountFeedback }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.freebie-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.freebie-list') ? 'active' : '' }}">
                            <i class="fas fa-gift"></i>
                            <span class="nav-text">Freebie List</span>
                            @if(($navCountFreebie ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#7c3aed;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountFreebie }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.addon.all-pending') }}" class="nav-item {{ request()->routeIs('sales.prototype.addon.all-pending') ? 'active' : '' }}">
                            <i class="fas fa-plus-circle"></i>
                            <span class="nav-text">Add-ons</span>
                            @if(($navCountAddon ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0d9488;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountAddon }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.refunds') }}" class="nav-item {{ request()->routeIs('sales.prototype.refunds') ? 'active' : '' }}">
                            <i class="fas fa-undo-alt"></i>
                            <span class="nav-text">Refunds</span>
                            @if(($navCountRefund ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#16a34a;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountRefund }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.rejected-cancelled') }}" class="nav-item {{ request()->routeIs('sales.prototype.rejected-cancelled') ? 'active' : '' }}">
                            <i class="fas fa-recycle"></i>
                            <span class="nav-text">Rejected &amp; Cancelled</span>
                            @if(($navCountRejected ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#b91c1c;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountRejected }}</span>@endif
                        </a>
                    </div>
                    @endif
                    @if(Auth::user()->isQa())
                    <!-- QA / Sales Agent Navigation -->
                    <div class="nav-section">
                        <div class="nav-section-title">Production</div>
                        <a href="{{ route('sales.prototype.kanban') }}" class="nav-item {{ request()->routeIs('sales.prototype.kanban') ? 'active' : '' }}">
                            <i class="fas fa-columns"></i>
                            <span class="nav-text">Kanban Board</span>
                            @if(($navCountKanban ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#2563eb;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountKanban }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.list') }}" class="nav-item {{ request()->routeIs('sales.prototype.list') ? 'active' : '' }}">
                            <i class="fas fa-list"></i>
                            <span class="nav-text">Manager List</span>
                        </a>
                        <a href="{{ route('sales.prototype.ga-order-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.ga-order-list') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-list"></i>
                            <span class="nav-text">GA Job List</span>
                            @if(($navCountGa ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0891b2;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountGa }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.backjobs') }}" class="nav-item {{ request()->routeIs('sales.prototype.backjobs') ? 'active' : '' }}">
                            <i class="fas fa-tools"></i>
                            <span class="nav-text">Backjob List</span>
                        </a>
                        <a href="{{ route('sales.prototype.priority-slideshow') }}" class="nav-item {{ request()->routeIs('sales.prototype.priority-slideshow*') ? 'active' : '' }}">
                            <i class="fas fa-play-circle"></i>
                            <span class="nav-text">Priority Slideshow</span>
                        </a>
                        <a href="{{ route('sales.prototype.calendar') }}" class="nav-item {{ request()->routeIs('sales.prototype.calendar') ? 'active' : '' }}">
                            <i class="fas fa-calendar-alt"></i>
                            <span class="nav-text">Calendar</span>
                        </a>
                    </div>
                    <div class="nav-section">
                        <div class="nav-section-title">Business</div>
                        <a href="{{ route('customers.index') }}" class="nav-item {{ request()->routeIs('customers.*') ? 'active' : '' }}">
                            <i class="fas fa-users"></i>
                            <span class="nav-text">Customers</span>
                        </a>
                    </div>
                    <div class="nav-section">
                        <div class="nav-section-title">My Sales</div>
                        <a href="{{ route('sales.team.dashboard') }}" class="nav-item {{ request()->routeIs('sales.team.dashboard') ? 'active' : '' }}">
                            <i class="fas fa-th-list"></i>
                            <span class="nav-text">My Sales Dashboard</span>
                        </a>
                        <a href="{{ route('sales.prototype.create') }}" class="nav-item {{ request()->routeIs('sales.prototype.create') ? 'active' : '' }}">
                            <i class="fas fa-plus-circle"></i>
                            <span class="nav-text">Add New Sale</span>
                        </a>
                        @include('partials.nav-layout-job', ['ljRouteName' => 'sales.layout-jobs', 'ljRouteIs' => 'sales.layout-jobs*', 'ljLabel' => 'Layout Job'])
                    </div>
                    @endif
                    {{-- (2026-12-03, Andrew) iPrint/Consol Manager (extra_roles) — hindi full prod
                         manager, kaya sariling section: Kanban + Manager List (sariling dept lang). --}}
                    @if(Auth::user()->isDeptManager() && !Auth::user()->isProdManager())
                    <div class="nav-section">
                        <div class="nav-section-title">Production · {{ Auth::user()->department }}</div>
                        <a href="{{ route('sales.prototype.kanban') }}" class="nav-item {{ request()->routeIs('sales.prototype.kanban') ? 'active' : '' }}">
                            <i class="fas fa-columns"></i>
                            <span class="nav-text">Kanban Board</span>
                        </a>
                        <a href="{{ route('sales.prototype.list') }}" class="nav-item {{ request()->routeIs('sales.prototype.list') ? 'active' : '' }}">
                            <i class="fas fa-list"></i>
                            <span class="nav-text">Manager List</span>
                        </a>
                        <a href="{{ route('sales.prototype.ga-order-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.ga-order-list') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-list"></i>
                            <span class="nav-text">GA Job List</span>
                            @if(($navCountGa ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0891b2;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountGa }}</span>@endif
                        </a>
                    </div>
                    <div class="nav-section">
                        <div class="nav-section-title">Manager Order List</div>
                        <a href="{{ route('sales.prototype.backjobs') }}" class="nav-item {{ request()->routeIs('sales.prototype.backjobs') ? 'active' : '' }}">
                            <i class="fas fa-tools"></i>
                            <span class="nav-text">Backjob List</span>
                            @if(($navCountBj ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#6d28d9;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountBj }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.production-feedback.list') }}" class="nav-item {{ request()->routeIs('sales.prototype.production-feedback*') ? 'active' : '' }}">
                            <i class="fas fa-comment-dots"></i>
                            <span class="nav-text">Production Feedback</span>
                        </a>
                        <a href="{{ route('sales.prototype.addon.all-pending') }}" class="nav-item {{ request()->routeIs('sales.prototype.addon.*') ? 'active' : '' }}">
                            <i class="fas fa-plus-circle"></i>
                            <span class="nav-text">Add-on Requests</span>
                            @if(($navCountAddon ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0891b2;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountAddon }}</span>@endif
                        </a>
                    </div>
                    @endif
                    @if(Auth::user()->isTrimmerQa())
                    <!-- Trimmer/QA Navigation (Andrew 2026-10-21) -->
                    <div class="nav-section">
                        <div class="nav-section-title">Production</div>
                        <a href="{{ route('sales.prototype.qa-job-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.qa-job-list') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-check"></i>
                            <span class="nav-text">QA Job List</span>
                        </a>
                        <a href="{{ route('sales.prototype.backjobs') }}" class="nav-item {{ request()->routeIs('sales.prototype.backjobs') ? 'active' : '' }}">
                            <i class="fas fa-tools"></i>
                            <span class="nav-text">Backjob List</span>
                        </a>
                    </div>
                    @endif
                    @if(Auth::user()->isCoo() || Auth::user()->isCpo() || Auth::user()->isCmo())
                    <div class="nav-section">
                        <div class="nav-section-title">Business</div>
                        <a href="{{ route('customers.index') }}" class="nav-item {{ request()->routeIs('customers.*') ? 'active' : '' }}">
                            <i class="fas fa-users"></i>
                            <span class="nav-text">Customers</span>
                        </a>
                    </div>
                    <div class="nav-section">
                        <div class="nav-section-title">Production</div>
                        <a href="{{ route('production.tracking') }}" class="nav-item {{ request()->routeIs('production.tracking') ? 'active' : '' }}">
                            <i class="fas fa-cogs"></i>
                            <span class="nav-text">Dashboard</span>
                        </a>
                        @if(Auth::user()->isCpo() || Auth::user()->isCmo())
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-columns"></i>
                            <span class="nav-text">Kanban Board</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-list"></i>
                            <span class="nav-text">Manager List</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                        @include('partials.nav-layout-job', ['ljRouteName' => 'sales.layout-jobs.all', 'ljRouteIs' => 'sales.layout-jobs.all', 'ljLabel' => 'Layout Job List', 'ljPayout' => ($navCountLayoutPayout ?? 0)])
                        @if(Auth::user()->isCmo())
                        <a href="{{ route('sales.prototype.ga-order-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.ga-order-list') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-list"></i>
                            <span class="nav-text">GA Job List</span>
                        </a>
                        @endif
                        @else
                        <a href="{{ route('sales.prototype.kanban') }}" class="nav-item {{ request()->routeIs('sales.prototype.kanban') ? 'active' : '' }}">
                            <i class="fas fa-columns"></i>
                            <span class="nav-text">Kanban Board</span>
                            @if(($navCountKanban ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#2563eb;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountKanban }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.list') }}" class="nav-item {{ request()->routeIs('sales.prototype.list') ? 'active' : '' }}">
                            <i class="fas fa-list"></i>
                            <span class="nav-text">Manager List</span>
                        </a>
                        <a href="{{ route('sales.prototype.ga-order-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.ga-order-list') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-list"></i>
                            <span class="nav-text">GA Job List</span>
                            @if(($navCountGa ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0891b2;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountGa }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.priority-slideshow') }}" class="nav-item {{ request()->routeIs('sales.prototype.priority-slideshow*') ? 'active' : '' }}">
                            <i class="fas fa-play-circle"></i>
                            <span class="nav-text">Priority Slideshow</span>
                        </a>
                        @include('partials.nav-layout-job', ['ljRouteName' => 'sales.layout-jobs.all', 'ljRouteIs' => 'sales.layout-jobs.all', 'ljLabel' => 'Layout Job List', 'ljPayout' => ($navCountLayoutPayout ?? 0)])
                        <a href="{{ route('sales.prototype.special-price-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.special-price-list') ? 'active' : '' }}">
                            <i class="fas fa-tags"></i>
                            <span class="nav-text">Special Price</span>
                        @if(($navCountSpecialPrice ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0f766e;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountSpecialPrice }}</span>@endif
                        </a>
                        @if(auth()->user() && (auth()->user()->isManager() || auth()->user()->isCoo()))
                        <a href="{{ route('sales.prototype.freebie-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.freebie-list') ? 'active' : '' }}">
                            <i class="fas fa-gift"></i>
                            <span class="nav-text">Freebie List</span>
                        @if(($navCountFreebie ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#7c3aed;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountFreebie }}</span>@endif
                        </a>
                        @endif
                        @if(auth()->user() && (auth()->user()->isAccountant() || auth()->user()->isAdmin()))
                        <a href="{{ route('sales.prototype.payment-review.accountant') }}" class="nav-item {{ request()->routeIs('sales.prototype.payment-review.accountant') ? 'active' : '' }}">
                            <i class="fas fa-file-invoice-dollar"></i>
                            <span class="nav-text">Payment Review</span>
                            @if(($navCountPaymentReview ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#ea580c;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountPaymentReview }}</span>@endif
                        </a>
                        @endif
                        @if(auth()->user() && (auth()->user()->isAdmin() || auth()->user()->isCoo()))
                        <a href="{{ route('sales.prototype.payment-review.executive') }}" class="nav-item {{ request()->routeIs('sales.prototype.payment-review.executive') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-check"></i>
                            <span class="nav-text">Close-out Review</span>
                            @if(($navCountCloseout ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#4f46e5;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountCloseout }}</span>@endif
                        </a>
                        @endif
                        {{-- (2026-12-08, Andrew) Bagong nav: pending replacement requests (read-only list).
                             Admin lang — parehong gate ng pahina (replacementApprovals). --}}
                        @if(auth()->user() && auth()->user()->isAdmin())
                        <a href="{{ route('sales.prototype.replacement-approvals') }}" class="nav-item {{ request()->routeIs('sales.prototype.replacement-approvals') ? 'active' : '' }}">
                            <i class="fas fa-recycle"></i>
                            <span class="nav-text">Replacement Approvals</span>
                            @if(($navCountReplacement ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#dc2626;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountReplacement }}</span>@endif
                        </a>
                        @endif
                        @endif
                        <a href="{{ route('sales.prototype.calendar') }}" class="nav-item {{ request()->routeIs('sales.prototype.calendar') ? 'active' : '' }}">
                            <i class="fas fa-calendar-alt"></i>
                            <span class="nav-text">Calendar</span>
                        </a>
                        <a href="{{ route('sales.prototype.refunds') }}" class="nav-item {{ request()->routeIs('sales.prototype.refunds') ? 'active' : '' }}">
                            <i class="fas fa-undo-alt"></i>
                            <span class="nav-text">Refunds</span>
                        @if(($navCountRefund ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#16a34a;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountRefund }}</span>@endif
                        </a>
                        <a href="{{ route('sales.verification') }}" class="nav-item {{ request()->routeIs('sales.verification') ? 'active' : '' }}">
                            <i class="fas fa-check-circle"></i>
                            <span class="nav-text">Payment Verification</span>
                            @if(($navCountPaymentVerify ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#059669;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountPaymentVerify }}</span>@endif
                        </a>
                        {{-- (2026-12-09, Andrew) Singil / Collections — KATABI/IBABA ng
                             Payment Verification. Pareho ng /sales/prototype/pending-payment
                             na may dagdag na "gaano na katagal naka-tag" (DISPATCH / UNPAID).
                             Read-only. TRIAL: si Andrew (user #1) lang muna ang may access. --}}
                        @if(auth()->check() && ((int) auth()->id() === 1 || auth()->user()->isAdmin() || auth()->user()->isCoo() || auth()->user()->isManager() || auth()->user()->isAccountant() || auth()->user()->isClassScoped() || auth()->user()->isDeptManager()))
                        <a href="{{ route('sales.prototype.pending-payment') }}" class="nav-item {{ request()->routeIs('sales.prototype.pending-payment') ? 'active' : '' }}">
                            <i class="fas fa-hand-holding-usd"></i>
                            <span class="nav-text">Collections (Singilan)</span>
                            @if(($navCountCollect ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0d9488;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountCollect }}</span>@endif
                        </a>
                        @endif
                        {{-- (2026-12-09, Andrew) DRAFT — settings ng automatic collection rules. --}}
                        @if(auth()->check() && (int) auth()->id() === 1)
                        <a href="{{ route('sales.prototype.collection-rules') }}" class="nav-item {{ request()->routeIs('sales.prototype.collection-rules') ? 'active' : '' }}">
                            <i class="fas fa-sliders-h"></i>
                            <span class="nav-text">Collection Rules</span>
                            <span class="nav-badge" style="background:#f59e0b;">DRAFT</span>
                        </a>
                        @endif
                        <a href="{{ route('sales.cash-flow') }}" class="nav-item {{ request()->routeIs('sales.cash-flow') ? 'active' : '' }}">
                            <i class="fas fa-chart-line"></i>
                            <span class="nav-text">Cash Flow</span>
                        </a>
                    </div>
                    <!-- Manager Order List shortcuts — same buttons as the Manager List page -->
                    <div class="nav-section">
                        <div class="nav-section-title">Manager Order List</div>
                        <a href="{{ route('sales.prototype.set-time-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.set-time-list*') ? 'active' : '' }}">
                            <i class="fas fa-clock"></i>
                            <span class="nav-text">Set Time List</span>
                            @if(($navCountSetTime ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#2563eb;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountSetTime }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.pending-approvals') }}" class="nav-item {{ request()->routeIs('sales.prototype.pending-approvals') ? 'active' : '' }}">
                            <i class="fas fa-hourglass-half"></i>
                            <span class="nav-text">Pending Approval</span>
                            @if(($navCountApproval ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#be185d;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountApproval }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.delays') }}" class="nav-item {{ request()->routeIs('sales.prototype.delays') ? 'active' : '' }}">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span class="nav-text">Delay List</span>
                            @if(($navCountDelay ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#dc3545;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountDelay }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.backjobs') }}" class="nav-item {{ request()->routeIs('sales.prototype.backjobs') ? 'active' : '' }}">
                            <i class="fas fa-tools"></i>
                            <span class="nav-text">Backjob List</span>
                            @if(($navCountBj ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#6d28d9;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountBj }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.production-feedback.list') }}" class="nav-item {{ request()->routeIs('sales.prototype.production-feedback.list') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-list"></i>
                            <span class="nav-text">Production Feedback</span>
                            @if(($navCountFeedback ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#d97706;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountFeedback }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.rejected-cancelled') }}" class="nav-item {{ request()->routeIs('sales.prototype.rejected-cancelled') ? 'active' : '' }}">
                            <i class="fas fa-recycle"></i>
                            <span class="nav-text">Rejected &amp; Cancelled</span>
                            @if(($navCountRejected ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#b91c1c;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountRejected }}</span>@endif
                        </a>
                    </div>
                    <div class="nav-section">
                        <div class="nav-section-title">Supplies</div>
                        @if(Auth::user()->isCmo())
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-boxes"></i>
                            <span class="nav-text">Inventory Management</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                        @else
                        <a href="{{ route('inventory.unified') }}" class="nav-item {{ request()->routeIs('inventory.unified') ? 'active' : '' }}">
                            <i class="fas fa-boxes"></i>
                            <span class="nav-text">Inventory Management</span>
                        </a>
                        @endif
                    </div>
                    <div class="nav-section">
                        <div class="nav-section-title">My Sales</div>
                        <a href="{{ route('sales.team.dashboard') }}" class="nav-item {{ request()->routeIs('sales.team.dashboard') ? 'active' : '' }}">
                            <i class="fas fa-th-list"></i>
                            <span class="nav-text">My Sales Dashboard</span>
                        </a>
                        <a href="{{ route('sales.prototype.create') }}" class="nav-item {{ request()->routeIs('sales.prototype.create') ? 'active' : '' }}">
                            <i class="fas fa-plus-circle"></i>
                            <span class="nav-text">Add New Sale</span>
                        </a>
                        @include('partials.nav-layout-job', ['ljRouteName' => 'sales.layout-jobs', 'ljRouteIs' => 'sales.layout-jobs*', 'ljLabel' => 'Layout Job'])
                    </div>
                    <div class="nav-section">
                        <div class="nav-section-title">Design</div>
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-paint-brush"></i>
                            <span class="nav-text">Design Studio</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                    </div>
                    <div class="nav-section">
                        <div class="nav-section-title">Analytics</div>
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-chart-line"></i>
                            <span class="nav-text">Analytics</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-file-alt"></i>
                            <span class="nav-text">Reports</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                    </div>
                    <div class="nav-section">
                        <div class="nav-section-title">Finance</div>
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-chart-pie"></i>
                            <span class="nav-text">Finance Dashboard</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-money-bill-wave"></i>
                            <span class="nav-text">Expenses</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-chart-line"></i>
                            <span class="nav-text">Sales</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-file-invoice-dollar"></i>
                            <span class="nav-text">Financial Reports</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                    </div>
                    @else
                    <!-- Show Business Operations only for NON-SALES AGENTS -->
                    @if(!Auth::user()->isSalesAgent() && !Auth::user()->isSalesRepresentative() && !Auth::user()->isProcurement() && !Auth::user()->isProdManager() && !Auth::user()->isGa() && !Auth::user()->isQa() && !Auth::user()->isTrimmerQa())
                    <!-- Business Operations (orders, pricing, customers, production — hidden from procurement) -->
                    <div class="nav-section">
                        <div class="nav-section-title">Business</div>
                        <a href="{{ route('orders.index') }}" class="nav-item {{ request()->routeIs('orders.*') ? 'active' : '' }}{{ $navDemoHide ? ' nav-demo-hidden' : '' }}">
                            <i class="fas fa-shopping-cart"></i>
                            <span class="nav-text">Orders</span>
                            <span class="nav-badge">24</span>
                        </a>
                        <a href="{{ route('master-products.index') }}" class="nav-item {{ request()->routeIs('master-products.*') || request()->routeIs('master-items.*') || request()->routeIs('product-pricing.*') ? 'active' : '' }}{{ $navDemoHide ? ' nav-demo-hidden' : '' }}">
                            <i class="fas fa-boxes-stacked"></i>
                            <span class="nav-text">Master Products &amp; Pricing</span>
                        </a>
                        <a href="{{ route('printing.public') }}" class="nav-item {{ request()->routeIs('printing.*') ? 'active' : '' }}{{ $navDemoHide ? ' nav-demo-hidden' : '' }}">
                            <i class="fas fa-calculator"></i>
                            <span class="nav-text">Pricing Calculator</span>
                        </a>
                        <a href="{{ route('customers.index') }}" class="nav-item {{ request()->routeIs('customers.*') ? 'active' : '' }}">
                            <i class="fas fa-users"></i>
                            <span class="nav-text">Customers</span>
                        </a>
                    </div>
                    @endif

                    <!-- Production Section -->
                    @if(!Auth::user()->isSalesAgent() && !Auth::user()->isSalesRepresentative() && !Auth::user()->isProcurement() && !Auth::user()->isProdManager() && !Auth::user()->isGa() && !Auth::user()->isQa() && !Auth::user()->isTrimmerQa())
                    <div class="nav-section">
                        <div class="nav-section-title">Production</div>
                        <a href="{{ route('production.tracking') }}" class="nav-item {{ request()->routeIs('production.tracking') ? 'active' : '' }}">
                            <i class="fas fa-cogs"></i>
                            <span class="nav-text">Dashboard</span>
                        </a>
                        <a href="{{ route('sales.prototype.kanban') }}" class="nav-item {{ request()->routeIs('sales.prototype.kanban') ? 'active' : '' }}">
                            <i class="fas fa-columns"></i>
                            <span class="nav-text">Kanban Board</span>
                            @if(($navCountKanban ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#2563eb;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountKanban }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.list') }}" class="nav-item {{ request()->routeIs('sales.prototype.list') ? 'active' : '' }}">
                            <i class="fas fa-list"></i>
                            <span class="nav-text">Manager List</span>
                        </a>
                        @if(Auth::user()->isAdmin())
                        <a href="{{ route('sales.prototype.ga-order-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.ga-order-list') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-list"></i>
                            <span class="nav-text">GA Job List</span>
                            @if(($navCountGa ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0891b2;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountGa }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.priority-slideshow') }}" class="nav-item {{ request()->routeIs('sales.prototype.priority-slideshow*') ? 'active' : '' }}">
                            <i class="fas fa-play-circle"></i>
                            <span class="nav-text">Priority Slideshow</span>
                        </a>
                        @include('partials.nav-layout-job', ['ljRouteName' => 'sales.layout-jobs.all', 'ljRouteIs' => 'sales.layout-jobs.all', 'ljLabel' => 'Layout Job List', 'ljPayout' => ($navCountLayoutPayout ?? 0)])
                        <a href="{{ route('sales.prototype.special-price-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.special-price-list') ? 'active' : '' }}">
                            <i class="fas fa-tags"></i>
                            <span class="nav-text">Special Price</span>
                        @if(($navCountSpecialPrice ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0f766e;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountSpecialPrice }}</span>@endif
                        </a>
                        @if(auth()->user() && (auth()->user()->isManager() || auth()->user()->isCoo()))
                        <a href="{{ route('sales.prototype.freebie-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.freebie-list') ? 'active' : '' }}">
                            <i class="fas fa-gift"></i>
                            <span class="nav-text">Freebie List</span>
                        @if(($navCountFreebie ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#7c3aed;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountFreebie }}</span>@endif
                        </a>
                        @endif
                        @if(auth()->user() && (auth()->user()->isAccountant() || auth()->user()->isAdmin()))
                        <a href="{{ route('sales.prototype.payment-review.accountant') }}" class="nav-item {{ request()->routeIs('sales.prototype.payment-review.accountant') ? 'active' : '' }}">
                            <i class="fas fa-file-invoice-dollar"></i>
                            <span class="nav-text">Payment Review</span>
                            @if(($navCountPaymentReview ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#ea580c;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountPaymentReview }}</span>@endif
                        </a>
                        @endif
                        @if(auth()->user() && (auth()->user()->isAdmin() || auth()->user()->isCoo()))
                        <a href="{{ route('sales.prototype.payment-review.executive') }}" class="nav-item {{ request()->routeIs('sales.prototype.payment-review.executive') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-check"></i>
                            <span class="nav-text">Close-out Review</span>
                            @if(($navCountCloseout ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#4f46e5;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountCloseout }}</span>@endif
                        </a>
                        @endif
                        {{-- (2026-12-08, Andrew) Bagong nav: pending replacement requests (read-only list).
                             Admin lang — parehong gate ng pahina (replacementApprovals). --}}
                        @if(auth()->user() && auth()->user()->isAdmin())
                        <a href="{{ route('sales.prototype.replacement-approvals') }}" class="nav-item {{ request()->routeIs('sales.prototype.replacement-approvals') ? 'active' : '' }}">
                            <i class="fas fa-recycle"></i>
                            <span class="nav-text">Replacement Approvals</span>
                            @if(($navCountReplacement ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#dc2626;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountReplacement }}</span>@endif
                        </a>
                        @endif
                        @endif
                        <a href="{{ route('sales.prototype.calendar') }}" class="nav-item {{ request()->routeIs('sales.prototype.calendar') ? 'active' : '' }}">
                            <i class="fas fa-calendar-alt"></i>
                            <span class="nav-text">Calendar</span>
                        </a>
                        <a href="{{ route('sales.prototype.refunds') }}" class="nav-item {{ request()->routeIs('sales.prototype.refunds') ? 'active' : '' }}">
                            <i class="fas fa-undo-alt"></i>
                            <span class="nav-text">Refunds</span>
                        @if(($navCountRefund ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#16a34a;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountRefund }}</span>@endif
                        </a>
                        <a href="{{ route('sales.verification') }}" class="nav-item {{ request()->routeIs('sales.verification') ? 'active' : '' }}">
                            <i class="fas fa-check-circle"></i>
                            <span class="nav-text">Payment Verification</span>
                            @if(($navCountPaymentVerify ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#059669;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountPaymentVerify }}</span>@endif
                        </a>
                        {{-- (2026-12-09, Andrew) Singil / Collections — KATABI/IBABA ng
                             Payment Verification. Pareho ng /sales/prototype/pending-payment
                             na may dagdag na "gaano na katagal naka-tag" (DISPATCH / UNPAID).
                             Read-only. TRIAL: si Andrew (user #1) lang muna ang may access. --}}
                        @if(auth()->check() && ((int) auth()->id() === 1 || auth()->user()->isAdmin() || auth()->user()->isCoo() || auth()->user()->isManager() || auth()->user()->isAccountant() || auth()->user()->isClassScoped() || auth()->user()->isDeptManager()))
                        <a href="{{ route('sales.prototype.pending-payment') }}" class="nav-item {{ request()->routeIs('sales.prototype.pending-payment') ? 'active' : '' }}">
                            <i class="fas fa-hand-holding-usd"></i>
                            <span class="nav-text">Collections (Singilan)</span>
                            @if(($navCountCollect ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0d9488;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountCollect }}</span>@endif
                        </a>
                        @endif
                        {{-- (2026-12-09, Andrew) DRAFT — settings ng automatic collection rules. --}}
                        @if(auth()->check() && (int) auth()->id() === 1)
                        <a href="{{ route('sales.prototype.collection-rules') }}" class="nav-item {{ request()->routeIs('sales.prototype.collection-rules') ? 'active' : '' }}">
                            <i class="fas fa-sliders-h"></i>
                            <span class="nav-text">Collection Rules</span>
                            <span class="nav-badge" style="background:#f59e0b;">DRAFT</span>
                        </a>
                        @endif
                        <a href="{{ route('procurement.orders.create') }}" class="nav-item {{ request()->routeIs('procurement.orders.create') || request()->routeIs('procurement.orders.*') ? 'active' : '' }}{{ $navDemoHide ? ' nav-demo-hidden' : '' }}">
                            <i class="fas fa-plus-circle"></i>
                            <span class="nav-text">Create Order</span>
                            <span class="nav-badge new">NEW</span>
                        </a>
                    </div>
                    <!-- Manager Order List shortcuts — same buttons as the Manager List page -->
                    <div class="nav-section">
                        <div class="nav-section-title">Manager Order List</div>
                        <a href="{{ route('sales.prototype.set-time-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.set-time-list*') ? 'active' : '' }}">
                            <i class="fas fa-clock"></i>
                            <span class="nav-text">Set Time List</span>
                            @if(($navCountSetTime ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#2563eb;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountSetTime }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.pending-approvals') }}" class="nav-item {{ request()->routeIs('sales.prototype.pending-approvals') ? 'active' : '' }}">
                            <i class="fas fa-hourglass-half"></i>
                            <span class="nav-text">Pending Approval</span>
                            @if(($navCountApproval ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#be185d;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountApproval }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.delays') }}" class="nav-item {{ request()->routeIs('sales.prototype.delays') ? 'active' : '' }}">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span class="nav-text">Delay List</span>
                            @if(($navCountDelay ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#dc3545;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountDelay }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.backjobs') }}" class="nav-item {{ request()->routeIs('sales.prototype.backjobs') ? 'active' : '' }}">
                            <i class="fas fa-tools"></i>
                            <span class="nav-text">Backjob List</span>
                            @if(($navCountBj ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#6d28d9;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountBj }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.production-feedback.list') }}" class="nav-item {{ request()->routeIs('sales.prototype.production-feedback.list') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-list"></i>
                            <span class="nav-text">Production Feedback</span>
                            @if(($navCountFeedback ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#d97706;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountFeedback }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.addon.all-pending') }}" class="nav-item {{ request()->routeIs('sales.prototype.addon.all-pending') ? 'active' : '' }}">
                            <i class="fas fa-plus-circle"></i>
                            <span class="nav-text">Add-ons</span>
                            @if(($navCountAddon ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0d9488;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountAddon }}</span>@endif
                        </a>
                        <a href="{{ route('sales.prototype.rejected-cancelled') }}" class="nav-item {{ request()->routeIs('sales.prototype.rejected-cancelled') ? 'active' : '' }}">
                            <i class="fas fa-recycle"></i>
                            <span class="nav-text">Rejected &amp; Cancelled</span>
                            @if(($navCountRejected ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#b91c1c;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountRejected }}</span>@endif
                        </a>
                    </div>
                    @endif

                    <!-- Inventory Management (visible to all including procurement) -->
                    @if(!Auth::user()->isSalesAgent() && !Auth::user()->isSalesRepresentative() && !Auth::user()->isProdManager() && !Auth::user()->isGa() && !Auth::user()->isQa() && !Auth::user()->isTrimmerQa())
                    <div class="nav-section{{ $navDemoHide ? ' nav-demo-hidden' : '' }}">
                        <div class="nav-section-title">Supplies</div>
                        <a href="{{ route('inventory.unified') }}" class="nav-item {{ request()->routeIs('inventory.unified') ? 'active' : '' }}">
                            <i class="fas fa-boxes"></i>
                            <span class="nav-text">Inventory Management</span>
                        </a>
                    </div>
                    @endif

                <!-- HR/Accountant/Agent (combined) — Finance (accountant side) -->
                @if(Auth::user()->isHrAccountantAgent())
                <div class="nav-section">
                    <div class="nav-section-title">Finance</div>
                    <a href="{{ route('sales.prototype.payment-review.accountant') }}" class="nav-item {{ request()->routeIs('sales.prototype.payment-review.accountant') ? 'active' : '' }}">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span class="nav-text">Payment Review</span>
                        @if(($navCountPaymentReview ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#ea580c;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountPaymentReview }}</span>@endif
                    </a>
                    <a href="{{ route('sales.verification') }}" class="nav-item {{ request()->routeIs('sales.verification') ? 'active' : '' }}">
                        <i class="fas fa-check-circle"></i>
                        <span class="nav-text">Payment Verification</span>
                        @if(($navCountPaymentVerify ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#059669;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountPaymentVerify }}</span>@endif
                    </a>
                    <a href="{{ route('sales.cash-flow') }}" class="nav-item {{ request()->routeIs('sales.cash-flow') ? 'active' : '' }}">
                        <i class="fas fa-chart-line"></i>
                        <span class="nav-text">Cash Flow</span>
                    </a>
                </div>
                @endif

                    {{-- Team Board: dapat lumabas sa LAHAT ng nagbebenta (Andrew 2026-10-22).
                         Kasama ang QA/Sales Agent, at kahit anong role na may sale. --}}
                    @php
                        $tbUser = Auth::user();
                        $tbPrimarySales = $tbUser->isAdmin() || $tbUser->isSalesAgent() || $tbUser->isSalesRepresentative();
                        $tbIsSeller = $tbPrimarySales
                            || stripos((string) $tbUser->position, 'sales') !== false
                            || \Illuminate\Support\Facades\Cache::remember('tb_seller_' . $tbUser->id, 600, function () use ($tbUser) {
                                return \App\Models\PrototypeSale::where('sales_agent_id', $tbUser->id)->exists();
                            });
                        $tbCanView = $tbUser->isAdmin()
                            || ($tbUser->isCoo() ?? false)
                            || \App\Models\SalesBoardSetting::current()->agents_can_view;
                    @endphp
                    @if($tbIsSeller && !$tbPrimarySales && $tbCanView)
                    <div class="nav-section">
                        <div class="nav-section-title">Team</div>
                        <a href="{{ route('sales.team.board') }}" class="nav-item {{ request()->routeIs('sales.team.board') ? 'active' : '' }}">
                            <i class="fas fa-trophy"></i>
                            <span class="nav-text">Team Board</span>
                        </a>
                    </div>
                    @endif

                    <!-- Sales Agent Navigation (Only for Sales Agents/Reps) -->
                    @if($tbPrimarySales ?? (Auth::user()->isAdmin() || Auth::user()->isSalesAgent() || Auth::user()->isSalesRepresentative()))
                    <div class="nav-section">
                        <div class="nav-section-title">My Sales</div>
                        <a href="{{ route('sales.team.dashboard') }}" class="nav-item {{ request()->routeIs('sales.team.dashboard') ? 'active' : '' }}">
                            <i class="fas fa-th-list"></i>
                            <span class="nav-text">My Sales Dashboard</span>
                        </a>
                        @if($tbCanView ?? false)
                        <a href="{{ route('sales.team.board') }}" class="nav-item {{ request()->routeIs('sales.team.board') ? 'active' : '' }}">
                            <i class="fas fa-trophy"></i>
                            <span class="nav-text">Team Board</span>
                        </a>
                        @endif
                        <a href="{{ route('sales.prototype.create') }}" class="nav-item {{ request()->routeIs('sales.prototype.create') ? 'active' : '' }}">
                            <i class="fas fa-plus-circle"></i>
                            <span class="nav-text">Add New Sale</span>
                        </a>
                        @include('partials.nav-layout-job', ['ljRouteName' => 'sales.layout-jobs', 'ljRouteIs' => 'sales.layout-jobs*', 'ljLabel' => 'Layout Job'])
                    </div>
                    @endif

                    {{-- Team Board Control Panel (Admin only) — Andrew 2026-10-15 --}}
                    @if(Auth::user()->isAdmin())
                    <div class="nav-section">
                        <div class="nav-section-title">Team Board</div>
                        <a href="{{ route('sales.team.board.settings') }}" class="nav-item {{ request()->routeIs('sales.team.board.settings') ? 'active' : '' }}">
                            <i class="fas fa-sliders-h"></i>
                            <span class="nav-text">Team Board Control</span>
                        </a>
                    </div>
                    @endif

                    <!-- Sales Agent: Business / Production / Design (own-customer scoping, CPO-style calendar) -->
                    @if(Auth::user()->isSalesAgent() || Auth::user()->isSalesRepresentative())
                    <div class="nav-section">
                        <div class="nav-section-title">Business</div>
                        <a href="{{ route('customers.index') }}" class="nav-item {{ request()->routeIs('customers.*') ? 'active' : '' }}">
                            <i class="fas fa-users"></i>
                            <span class="nav-text">Customers</span>
                        </a>
                    </div>
                    <div class="nav-section">
                        <div class="nav-section-title">Production</div>
                        <a href="{{ route('sales.prototype.calendar') }}" class="nav-item {{ request()->routeIs('sales.prototype.calendar') ? 'active' : '' }}">
                            <i class="fas fa-calendar-alt"></i>
                            <span class="nav-text">Calendar</span>
                        </a>
                    </div>
                    <div class="nav-section">
                        <div class="nav-section-title">Design</div>
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-paint-brush"></i>
                            <span class="nav-text">Design Studio</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                    </div>
                    @endif

                    <!-- GA Navigation (Only for GA/Agent users) -->
                    @if(Auth::user()->isGa())
                    @php $gaIsAgent = str_contains(strtolower(Auth::user()->position ?? ''), 'agent'); $gaIsExternal = Auth::user()->isExternalGa(); @endphp
                    @if($gaIsAgent)
                    <div class="nav-section">
                        <div class="nav-section-title">Business</div>
                        <a href="{{ route('customers.index') }}" class="nav-item {{ request()->routeIs('customers.*') ? 'active' : '' }}">
                            <i class="fas fa-users"></i>
                            <span class="nav-text">Customers</span>
                        </a>
                    </div>
                    @endif
                    <div class="nav-section">
                        <div class="nav-section-title">Production</div>
                        <a href="{{ route('sales.prototype.ga-order-list') }}" class="nav-item {{ request()->routeIs('sales.prototype.ga-order-list') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-list"></i>
                            <span class="nav-text">GA Job List</span>
                            @if(($navCountGa ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#0891b2;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountGa }}</span>@endif
                        </a>
                        @if(!$gaIsExternal)
                        <a href="{{ route('sales.prototype.backjobs') }}" class="nav-item {{ request()->routeIs('sales.prototype.backjobs') ? 'active' : '' }}">
                            <i class="fas fa-tools"></i>
                            <span class="nav-text">Backjob List</span>
                        </a>
                        <a href="{{ route('sales.prototype.calendar') }}" class="nav-item {{ request()->routeIs('sales.prototype.calendar') ? 'active' : '' }}">
                            <i class="fas fa-calendar-alt"></i>
                            <span class="nav-text">Calendar</span>
                        </a>
                        @endif
                    </div>
                    @if($gaIsAgent)
                    <div class="nav-section">
                        <div class="nav-section-title">My Sales</div>
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-th-list"></i>
                            <span class="nav-text">My Sales Dashboard</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                        <span class="nav-item nav-disabled">
                            <i class="fas fa-plus-circle"></i>
                            <span class="nav-text">Add New Sale</span>
                            <span style="margin-left:auto;font-size:9px;font-weight:600;background:#334155;color:#94a3b8;padding:1px 6px;border-radius:8px;letter-spacing:0.5px;">Soon</span>
                        </span>
                    </div>
                    @endif
                    <div class="nav-section">
                        <div class="nav-section-title">My Layout</div>
                        @include('partials.nav-layout-job', ['ljRouteName' => 'sales.layout-jobs', 'ljRouteIs' => 'sales.layout-jobs', 'ljLabel' => 'Layout Job'])
                    </div>
                    @if(!$gaIsExternal)
                    <div class="nav-section">
                        <div class="nav-section-title">My Work</div>
                        <a href="{{ route('sales.prototype.production-feedback.list') }}" class="nav-item {{ request()->routeIs('sales.prototype.production-feedback.list') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-check"></i>
                            <span class="nav-text">Production Feedback</span>
                        </a>
                        <a href="{{ route('sales.team.delays') }}" class="nav-item {{ request()->routeIs('sales.team.delays') ? 'active' : '' }}">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span class="nav-text">My Delays</span>
                            @if(($navCountAgentDelay ?? 0) > 0)<span style="margin-left:auto;font-size:10px;font-weight:700;background:#b45309;color:#fff;padding:1px 7px;border-radius:10px;">{{ $navCountAgentDelay }}</span>@endif
                        </a>
                    </div>
                    @endif
                    @endif

                    <!-- Artist Navigation (Only for Artists) -->
                    @if(Auth::user()->isArtist())
                    <div class="nav-section">
                        <div class="nav-section-title">My Work</div>
                        <a href="{{ route('sales.prototype.production-feedback.list') }}" class="nav-item {{ request()->routeIs('sales.prototype.production-feedback.list') ? 'active' : '' }}">
                            <i class="fas fa-clipboard-check"></i>
                            <span class="nav-text">Production Feedback</span>
                        </a>
                    </div>
                    @endif

                    <!-- Design & Analytics (hidden from procurement) -->
                    @if(!Auth::user()->isSalesAgent() && !Auth::user()->isSalesRepresentative() && !Auth::user()->isProcurement() && !Auth::user()->isProdManager() && !Auth::user()->isGa() && !Auth::user()->isQa() && !Auth::user()->isTrimmerQa())
                    <div class="nav-section">
                        <div class="nav-section-title">Design</div>
                        <a href="{{ route('design.studio') }}" class="nav-item {{ request()->routeIs('design.*') ? 'active' : '' }}">
                            <i class="fas fa-paint-brush"></i>
                            <span class="nav-text">Design Studio</span>
                        </a>
                    </div>

                    <div class="nav-section{{ $navDemoHide ? ' nav-demo-hidden' : '' }}">
                        <div class="nav-section-title">Analytics</div>
                        <a href="{{ route('analytics.dashboard') }}" class="nav-item {{ request()->routeIs('analytics.*') ? 'active' : '' }}">
                            <i class="fas fa-chart-line"></i>
                            <span class="nav-text">Analytics</span>
                        </a>
                        <a href="{{ route('reports.index') }}" class="nav-item {{ request()->routeIs('reports.*') ? 'active' : '' }}">
                            <i class="fas fa-file-alt"></i>
                            <span class="nav-text">Reports</span>
                        </a>
                    </div>
                    @endif

                    <!-- Finance (visible to all including procurement) -->
                    @if(!Auth::user()->isSalesAgent() && !Auth::user()->isSalesRepresentative() && !Auth::user()->isProdManager() && !Auth::user()->isGa() && !Auth::user()->isQa() && !Auth::user()->isTrimmerQa())
                    <div class="nav-section{{ $navDemoHide ? ' nav-demo-hidden' : '' }}">
                        <div class="nav-section-title">Finance</div>
                        <a href="{{ route('finance.dashboard') }}" class="nav-item {{ request()->routeIs('finance.dashboard') ? 'active' : '' }}">
                            <i class="fas fa-chart-pie"></i>
                            <span class="nav-text">Finance Dashboard</span>
                        </a>
                        <a href="{{ route('finance.expenses') }}" class="nav-item {{ request()->routeIs('finance.expenses') ? 'active' : '' }}">
                            <i class="fas fa-money-bill-wave"></i>
                            <span class="nav-text">Expenses</span>
                        </a>
                        <a href="{{ route('finance.sales') }}" class="nav-item {{ request()->routeIs('finance.sales') ? 'active' : '' }}">
                            <i class="fas fa-chart-line"></i>
                            <span class="nav-text">Sales</span>
                        </a>
                        <a href="{{ route('finance.reports') }}" class="nav-item {{ request()->routeIs('finance.reports') ? 'active' : '' }}">
                            <i class="fas fa-file-invoice-dollar"></i>
                            <span class="nav-text">Financial Reports</span>
                        </a>
                    </div>

                    <!-- Administration (Admin Only) -->
                    @if(Auth::user()->isAdmin())
                    <div class="nav-section{{ $navDemoHide ? ' nav-demo-hidden' : '' }}">
                        <div class="nav-section-title">Administration</div>
                        <a href="{{ route('admin.dashboard') }}" class="nav-item {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                            <i class="fas fa-cogs"></i>
                            <span class="nav-text">Admin Dashboard</span>
                        </a>
                        <a href="{{ route('admin.users.index') }}" class="nav-item {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                            <i class="fas fa-users-cog"></i>
                            <span class="nav-text">User Management</span>
                        </a>
                        <a href="{{ route('sales-agents.index') }}" class="nav-item {{ request()->routeIs('sales-agents.*') ? 'active' : '' }}">
                            <i class="fas fa-user-tie"></i>
                            <span class="nav-text">Sales Agents</span>
                        </a>
                        <a href="{{ route('admin.settings') }}" class="nav-item {{ request()->routeIs('admin.settings') ? 'active' : '' }}">
                            <i class="fas fa-sliders-h"></i>
                            <span class="nav-text">System Settings</span>
                        </a>
                    </div>
                    {{-- (2026-12-03, Andrew) TV Production Queue — ADMIN ONLY.
                         Walang ibang role (prod_manager/GA/QA) ang makakakita nito sa nav.
                         Ang pages mismo ay may sariling controller gate. --}}
                    <div class="nav-section{{ $navDemoHide ? ' nav-demo-hidden' : '' }}">
                        <div class="nav-section-title">TV Queue</div>
                        <a href="{{ route('production.queue-slideshow', ['per' => 9, 'sec' => 7]) }}" class="nav-item {{ request()->routeIs('production.queue-slideshow*') ? 'active' : '' }}">
                            <i class="fas fa-tv"></i>
                            <span class="nav-text">Queue Slideshow</span>
                        </a>
                        <a href="{{ route('production.queue-list') }}" class="nav-item {{ request()->routeIs('production.queue-list') ? 'active' : '' }}">
                            <i class="fas fa-list-ol"></i>
                            <span class="nav-text">Queue List</span>
                        </a>
                        <a href="{{ route('sales.prototype.priority-slideshow') }}" class="nav-item {{ request()->routeIs('sales.prototype.priority-slideshow*') ? 'active' : '' }}">
                            <i class="fas fa-play-circle"></i>
                            <span class="nav-text">Priority Slideshow</span>
                        </a>
                    </div>
                    @endif
                    @endif
                    @endif

                    <!-- User Account -->
                    <div class="nav-section">
                        <div class="nav-section-title">Account</div>
                        <a href="{{ route('profile.edit') }}" class="nav-item {{ request()->routeIs('profile.*') ? 'active' : '' }}">
                            <i class="fas fa-user"></i>
                            <span class="nav-text">Profile</span>
                        </a>
                        <form method="POST" action="{{ route('logout') }}" class="logout-form">
                            @csrf
                            <button type="submit" class="nav-item logout-btn">
                                <i class="fas fa-sign-out-alt"></i>
                                <span class="nav-text">Log Out</span>
                            </button>
                        </form>
                    </div>
                    @else
                    <!-- Public Navigation -->
                    <div class="nav-section">
                        <div class="nav-section-title">Access</div>
                        <a href="{{ route('login') }}" class="nav-item {{ request()->routeIs('login') ? 'active' : '' }}">
                            <i class="fas fa-sign-in-alt"></i>
                            <span class="nav-text">Login</span>
                        </a>
                        <a href="{{ route('register') }}" class="nav-item {{ request()->routeIs('register') ? 'active' : '' }}">
                            <i class="fas fa-user-plus"></i>
                            <span class="nav-text">Register</span>
                        </a>
                    </div>
                    @endauth
                                    @endif  {{-- /Warehouse TV --}}
</nav>

                <!-- Sidebar Footer -->
                <div class="sidebar-footer">
                    <div class="system-status">
                        <div class="status-indicator active"></div>
                        <span>System Online</span>
                    </div>
                    <div class="sidebar-version">v1.0.0</div>
                </div>
            </aside>

            <!-- Main Content Area -->
            <div class="main-content" id="mainContent">
                <!-- Top Header Bar -->
                <header class="top-header">
                    <div class="header-left">
                        <button class="mobile-menu-btn" onclick="toggleSidebar()">
                            <i class="fas fa-bars"></i>
                        </button>
                        <div class="page-title">
                            @yield('page-title', 'Dashboard')
                        </div>

                        {{-- Persistent scrolling reminders (per-user ticker). Andrew 2026-10-12.
                             Add a user id here + messages to show an always-visible marquee
                             beside the page title. Scoped per user so it can't affect others. --}}
                        @php
                            $hdTickerMap = [
                                22 => ['MAG BASA NANG COMMENTS', 'MAG BASA NANG FORM', 'TIGNAN ANG MOCK UP', 'SIGE KA MADAGDAGAN NANAMAN DAMAGE REPORT MO'],
                            ];
                            $hdTickerMsgs = $hdTickerMap[auth()->id()] ?? [];
                        @endphp
                        @if(!empty($hdTickerMsgs))
                        <div class="hd-ticker" title="Reminders">
                            <div class="hd-ticker-track">
                                @for($hdT = 0; $hdT < 2; $hdT++)
                                    @foreach($hdTickerMsgs as $hdMsg)
                                        <span class="hd-ticker-item">{{ $hdMsg }}</span>
                                    @endforeach
                                @endfor
                            </div>
                        </div>
                        <style>
                            .hd-ticker{display:flex;align-items:center;gap:.5rem;background:linear-gradient(90deg,#fef3c7,#fde68a);border:1px solid #f59e0b;border-radius:999px;padding:.3rem .9rem;flex:0 1 auto;max-width:min(58vw,760px);overflow:hidden;box-shadow:0 2px 6px rgba(245,158,11,.25);min-width:0;}
                            .hd-ticker-track{display:inline-flex;gap:2.5rem;white-space:nowrap;animation:hdTicker 18s linear infinite;will-change:transform;}
                            .hd-ticker-item{font-weight:800;color:#92400e;font-size:.95rem;letter-spacing:.03em;text-transform:uppercase;}
                            .hd-ticker:hover .hd-ticker-track{animation-play-state:paused;}
                            @keyframes hdTicker{from{transform:translateX(0)}to{transform:translateX(-50%)}}
                            @media (max-width:768px){.hd-ticker{display:none;}}
                        </style>
                        @endif
                    </div>
                    
                    @auth
                    <div class="header-right">
                        <!-- Quick Actions -->
                        <div class="quick-actions">
                            <button class="header-btn" title="Search">
                                <i class="fas fa-search"></i>
                            </button>
                            <div class="dropdown d-inline-block">
                                <button class="header-btn dropdown-toggle" data-bs-toggle="dropdown" title="Notifications">
                                    <i class="fas fa-bell"></i>
                                    @if($navNotificationCount > 0 || $navPendingVerifications > 0 || ($navSaleVerificationCount ?? 0) > 0)
                                    <span class="notification-badge">{{ $navNotificationCount + $navPendingVerifications + ($navSaleVerificationCount ?? 0) }}</span>
                                    @endif
                                </button>
                                <div class="dropdown-menu dropdown-menu-end shadow" style="min-width: 380px; max-height: 480px; overflow-y: auto;">
                                    @if($navSaleVerificationCount > 0)
                                    <div class="px-3 py-2 border-bottom" style="background:#eff6ff;">
                                        <div class="d-flex align-items-center gap-2 mb-1">
                                            <i class="fas fa-bell text-primary"></i>
                                            <strong class="small">{{ $navSaleVerificationCount }} payment verification request(s)</strong>
                                        </div>
                                        @foreach($navSaleVerificationNotifs as $sv)
                                        <a href="{{ route('sales.verification') }}" class="text-decoration-none d-block py-1" style="border-bottom:1px dashed #dbeafe;">
                                            <div class="small"><strong>{{ $sv->title }}</strong>@if($sv->reminder_count > 1) <span class="badge bg-primary" style="font-size:9px;">Request #{{ $sv->reminder_count }}</span>@endif</div>
                                            <div class="small text-muted text-truncate">{{ $sv->message }}</div>
                                            <small class="text-muted" style="font-size:10px;">{{ $sv->fromUser?->display_label }} &middot; {{ $sv->created_at->diffForHumans() }}</small>
                                        </a>
                                        @endforeach
                                        <a href="{{ route('sales.verification') }}" class="small text-primary text-decoration-none d-block mt-1">Go to Payment Verification &rarr;</a>
                                    </div>
                                    @endif
                                    @if($navPendingVerifications > 0)
                                    <div class="px-3 py-2 bg-warning bg-opacity-10 border-bottom">
                                        <a href="{{ route('procurement.orders.index', ['status' => 'for_verification']) }}" class="text-decoration-none d-flex align-items-center gap-2">
                                            <i class="fas fa-clipboard-check text-warning"></i>
                                            <strong class="small">{{ $navPendingVerifications }} order(s)</strong>
                                            <span class="small text-muted">pending verification</span>
                                            <i class="fas fa-arrow-right ms-auto small text-muted"></i>
                                        </a>
                                    </div>
                                    @endif
                                    <h6 class="dropdown-header small text-muted text-uppercase">Procurement Notifications</h6>
                                    @forelse($navUnreadNotifications as $n)
                                    <a class="dropdown-item" href="{{ route('procurement.orders.show', $n->procurement_order_id) }}">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div style="max-width: 280px;">
                                                <span class="badge bg-{{ $n->type === 'urgent' ? 'danger' : ($n->type === 'reminder' ? 'warning' : 'info') }} me-1" style="font-size:9px;">{{ ucfirst($n->type) }}</span>
                                                <strong class="small">{{ $n->title }}</strong>
                                                @if($n->message)<p class="mb-0 small text-muted text-truncate">{{ $n->message }}</p>@endif
                                                <small class="text-muted" style="font-size:10px;">{{ $n->fromUser?->display_label }} &middot; {{ $n->created_at->diffForHumans() }}</small>
                                            </div>
                                            <form method="POST" action="{{ route('procurement.notifications.read', $n->id) }}" class="d-inline ms-1">
                                                @csrf @method('PUT')
                                                <button type="submit" class="btn btn-sm btn-link text-muted p-0" title="Mark as read"><i class="fas fa-check-circle"></i></button>
                                            </form>
                                        </div>
                                    </a>
                                    @if(!$loop->last)<hr class="my-1">@endif
                                    @empty
                                    <div class="text-center py-3 text-muted small">
                                        <i class="fas fa-check-circle fa-2x mb-1"></i>
                                        <p class="mb-0">All caught up!</p>
                                    </div>
                                    @endforelse
                                    @if($navNotificationCount > 0)
                                    <div class="text-center py-1 border-top">
                                        <a href="{{ route('procurement.orders.index') }}" class="small text-muted">View all orders</a>
                                    </div>
                                    @endif
                                </div>
                            </div>
                            <button class="header-btn" title="Help">
                                <i class="fas fa-question-circle"></i>
                            </button>
                        </div>

                        <!-- User Menu -->
                        <div class="user-menu">
                            <button class="user-menu-toggle" onclick="toggleUserMenu()">
                                <div class="user-avatar-small clickable-avatar" title="Click to change profile picture" onclick="event.stopPropagation(); document.getElementById('avatarInput').click();">
                                    @if(Auth::user()->avatar_url)
                                    <img src="{{ Auth::user()->avatar_url }}" alt="{{ Auth::user()->name }}">
                                    @else
                                    {{ strtoupper(substr(Auth::user()->name, 0, 1)) }}
                                    @endif
                                </div>
                                <span class="user-name-short">@if(Auth::user()->position){{ Auth::user()->first_name }} · {{ Auth::user()->position }}@elseif(Auth::user()->isAdmin())Administrator@elseif(Auth::user()->isSalesAgent())Sales Agent@elseif(Auth::user()->isSalesRepresentative())Sales Representative@elseif(Auth::user()->isStaff())Staff@elseif(Auth::user()->isArtist())Artist@elseif(Auth::user()->isCustomer())Customer@else{{ Auth::user()->first_name }}@endif</span>
                                <i class="fas fa-chevron-down"></i>
                            </button>
                            
                            <div class="user-menu-dropdown" id="userMenu">
                                <div class="user-menu-header">
                                    <div class="user-avatar-medium clickable-avatar" title="Click to change profile picture" onclick="event.stopPropagation(); document.getElementById('avatarInput').click();">
                                        @if(Auth::user()->avatar_url)
                                        <img src="{{ Auth::user()->avatar_url }}" alt="{{ Auth::user()->name }}">
                                        @else
                                        {{ strtoupper(substr(Auth::user()->name, 0, 1)) }}
                                        @endif
                                    </div>
                                    <div>
                                        <div class="user-name-medium">{{ Auth::user()->name }}</div>
                                        @if(Auth::user()->position)
                                        <div style="font-size:12px;font-weight:700;color:#7c3aed;margin:2px 0;">{{ Auth::user()->position }}</div>
                                        @endif
                                        <div class="user-email">{{ Auth::user()->email }}</div>
                                    </div>
                                </div>
                                
                                <div class="user-menu-items">
                                    <a href="{{ route('profile.edit') }}" class="user-menu-item">
                                        <i class="fas fa-user"></i>
                                        Profile Settings
                                    </a>
                                    
                                    @if(Auth::user()->isAdmin())
                                    <a href="{{ route('admin.settings') }}" class="user-menu-item">
                                        <i class="fas fa-cog"></i>
                                        System Settings
                                    </a>
                                    @endif

                                    @if(Auth::user()->canSwitchAccount() && Auth::user()->linkedUser)
                                    <form method="POST" action="{{ route('account.switch') }}" class="logout-form">
                                        @csrf
                                        <button type="submit" class="user-menu-item">
                                            <i class="fas fa-exchange-alt"></i>
                                            Switch to {{ Auth::user()->linkedUser->position ?: 'Agent' }}
                                        </button>
                                    </form>
                                    @endif
                                    
                                    <div class="user-menu-divider"></div>
                                    
                                    <form method="POST" action="{{ route('logout') }}" class="logout-form">
                                        @csrf
                                        <button type="submit" class="user-menu-item logout-btn">
                                            <i class="fas fa-sign-out-alt"></i>
                                            Log Out
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endauth
                </header>

                <!-- Page Content -->
                <main class="content-area">
                    <!-- Page Header Slot -->
                    @isset($header)
                        <div class="page-header">
                            {{ $header }}
                        </div>
                    @endisset

                    <!-- Main Content Slot -->
                    <div class="page-content">
                        @yield('content')
                    </div>
                </main>
            </div>
        </div>

        <script>
            // Sidebar toggle functionality
            function toggleSidebar() {
                const sidebar = document.getElementById('sidebar');
                const mainContent = document.getElementById('mainContent');
                sidebar.classList.toggle('collapsed');
                mainContent.classList.toggle('expanded');
                
                // Save state to localStorage
                const isCollapsed = sidebar.classList.contains('collapsed');
                localStorage.setItem('sidebarCollapsed', isCollapsed);
            }

            // User menu toggle
            function toggleUserMenu() {
                const userMenu = document.getElementById('userMenu');
                userMenu.style.display = userMenu.style.display === 'block' ? 'none' : 'block';
            }

            // Close user menu when clicking outside
            document.addEventListener('click', function(e) {
                const userMenu = document.getElementById('userMenu');
                const userToggle = document.querySelector('.user-menu-toggle');
                
                if (userMenu && !userMenu.contains(e.target) && !userToggle.contains(e.target)) {
                    userMenu.style.display = 'none';
                }
            });

            // Avatar click-to-upload: auto-submit when a file is selected
            function setupAvatarUpload() {
                const avatarForm = document.getElementById('avatarUploadForm');
                const avatarInput = document.getElementById('avatarInput');
                if (!avatarForm || !avatarInput) return;
                avatarInput.addEventListener('change', function() {
                    if (this.files && this.files.length > 0) {
                        avatarForm.submit();
                    }
                });
            }
            document.addEventListener('DOMContentLoaded', setupAvatarUpload);

            // Initialize sidebar state from localStorage
            document.addEventListener('DOMContentLoaded', function() {
                const sidebar = document.getElementById('sidebar');
                const mainContent = document.getElementById('mainContent');
                const userMenu = document.getElementById('userMenu');
                
                // Only collapse if explicitly saved in localStorage
                const sidebarCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
                
                if (sidebarCollapsed) {
                    sidebar.classList.add('collapsed');
                    mainContent.classList.add('expanded');
                }

                // Close user menu on page load
                if (userMenu) {
                    userMenu.style.display = 'none';
                }
                
                // On mobile, show sidebar by default (not collapsed)
                if (window.innerWidth < 768) {
                    // On mobile, we want it collapsed by default
                    sidebar.classList.add('collapsed');
                    mainContent.classList.add('expanded');
                }
            });

            // Auto-hide sidebar on mobile after navigation
            document.querySelectorAll('.nav-item').forEach(item => {
                item.addEventListener('click', function() {
                    if (window.innerWidth < 768) {
                        const sidebar = document.getElementById('sidebar');
                        const mainContent = document.getElementById('mainContent');
                        sidebar.classList.add('collapsed');
                        mainContent.classList.add('expanded');
                    }
                });
            });

            // Inventory dropdown toggle
            document.querySelectorAll('.nav-dropdown-toggle').forEach(toggle => {
                toggle.addEventListener('click', function(e) {
                    console.log('Dropdown toggle clicked');
                    e.preventDefault();
                    e.stopPropagation();
                    
                    const dropdown = this.closest('.nav-dropdown');
                    console.log('Toggling dropdown active state');
                    dropdown.classList.toggle('active');
                    
                    // Close other dropdowns
                    document.querySelectorAll('.nav-dropdown').forEach(other => {
                        if (other !== dropdown) {
                            other.classList.remove('active');
                        }
                    });
                    
                    // Debug: log current state
                    console.log('Dropdown active:', dropdown.classList.contains('active'));
                    console.log('Dropdown menu:', dropdown.querySelector('.nav-dropdown-menu'));
                });
            });

            // Close dropdowns when clicking outside
            document.addEventListener('click', function(e) {
                if (!e.target.closest('.nav-dropdown')) {
                    document.querySelectorAll('.nav-dropdown').forEach(dropdown => {
                        dropdown.classList.remove('active');
                    });
                }
            });

            // Responsive behavior - update on resize
            window.addEventListener('resize', function() {
                const sidebar = document.getElementById('sidebar');
                const mainContent = document.getElementById('mainContent');
                
                if (window.innerWidth < 768) {
                    // On mobile, collapse sidebar
                    sidebar.classList.add('collapsed');
                    mainContent.classList.add('expanded');
                } else {
                    // On desktop, expand sidebar (unless user collapsed it)
                    const sidebarCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
                    if (!sidebarCollapsed) {
                        sidebar.classList.remove('collapsed');
                        mainContent.classList.remove('expanded');
                    }
                }
            });
        </script>
        
        <!-- Bootstrap 5 JavaScript Bundle with Popper -->
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script>
        
        <!-- Hidden avatar upload form (triggered by clicking the avatar box) -->
        @auth
        <form id="avatarUploadForm" action="{{ route('profile.avatar.update') }}" method="POST" enctype="multipart/form-data" style="display:none;">
            @csrf
            <input type="file" name="avatar" id="avatarInput" accept="image/*">
        </form>
        @endauth

        {{-- Reference # minimum-length guard (Andrew 2026-09-17)
             Rule: reference number dapat minimum 6 characters; kapag 1-5 chars → warning + block sa submit.
             Central ito: awtomatikong sumasakop sa lahat ng reference inputs (native forms, AJAX forms). --}}
        <script>
        (function () {
            var MIN = 6;
            var SEL = 'input[name="reference_number"], input[name="payment_reference"], input[name="new_reference_number"]';

            function anchorFor(el) { return el.closest('.input-group') || el; }
            function noteFor(el) {
                var a = anchorFor(el);
                var n = a.nextElementSibling;
                return (n && n.classList && n.classList.contains('ref-min-note')) ? n : null;
            }
            function check(el) {
                if (!el || !el.value && el.value !== '') return true;
                var v = (el.value || '').trim();
                var bad = v.length > 0 && v.length < MIN;
                var note = noteFor(el);
                if (bad) {
                    el.classList.add('is-invalid');
                    if (!note) {
                        note = document.createElement('div');
                        note.className = 'ref-min-note text-danger small mt-1';
                        anchorFor(el).insertAdjacentElement('afterend', note);
                    }
                    note.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Masyadong maikli ang Reference # (' + v.length + ' characters). Minimum 6 characters.';
                } else {
                    el.classList.remove('is-invalid');
                    if (note) note.remove();
                }
                return !bad;
            }
            // Global helper — matawag sa custom JS submit handlers (fetch/AJAX).
            window.refLenOK = function (el) { return check(el); };
            window.refLenScan = function (scope) {
                var bad = [];
                (scope || document).querySelectorAll(SEL).forEach(function (el) { if (!check(el)) bad.push(el); });
                return bad;
            };

            // Live warning habang nagta-type / pag-alis ng focus (delegated — sakop pati dynamic/modal inputs).
            document.addEventListener('input', function (e) { if (e.target && e.target.matches && e.target.matches(SEL)) check(e.target); }, true);
            document.addEventListener('blur',  function (e) { if (e.target && e.target.matches && e.target.matches(SEL)) check(e.target); }, true);

            // Block ang native/AJAX form submit kung may kulang sa 6 characters.
            document.addEventListener('submit', function (e) {
                if (!e.target || !e.target.querySelectorAll) return;
                var bad = window.refLenScan(e.target);
                if (bad.length) {
                    e.preventDefault();
                    e.stopPropagation();
                    alert('Minimum 6 characters ang Reference #. Pakihabaan muna bago i-submit.');
                    bad[0].focus();
                }
            }, true);
        })();
        </script>

        {{-- Readable <datalist> suggestions (Andrew 2026-09-25)
             Native <datalist> popups cannot be styled (Chrome ignores `datalist option`
             colors and only partially follows color-scheme), so on some machines they
             render white-on-white and the values (e.g. Brand/Size/Color filters) are
             unreadable. This progressively enhances every text `input[list]` into a
             custom dropdown we fully control: white background + black text, so it is
             always legible. Native behaviour is otherwise preserved (typing, keyboard
             nav, input/change events fired for existing handlers). --}}
        <script>
        (function () {
            if (window.__datalistEnh) return;
            window.__datalistEnh = true;
            var TEXTY = ['', 'text', 'search', 'url', 'email', 'tel'];
            var listEl = null, input = null, items = [], idx = -1;

            var style = document.createElement('style');
            style.textContent = ''
              + '.dlfox{position:fixed;z-index:3000;background:#fff;color:#111;border:1px solid #adb5bd;'
              + 'border-radius:.375rem;box-shadow:0 8px 22px rgba(0,0,0,.22);max-height:260px;overflow-y:auto;'
              + 'font-size:.875rem;padding:.25rem 0;}'
              + '.dlfox .dlfox-item{padding:.35rem .75rem;cursor:pointer;color:#111;background:#fff;'
              + 'white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}'
              + '.dlfox .dlfox-item:hover,.dlfox .dlfox-item.active{background:#0d6efd;color:#fff;}'
              + '.dlfox .dlfox-none{padding:.35rem .75rem;color:#6c757d;}';
            document.head.appendChild(style);

            function optsFor(el) {
                var dl = document.getElementById(el.__dlId);
                if (!dl) return [];
                return Array.prototype.map.call(dl.options, function (o) { return o.value; })
                    .filter(function (v) { return v !== ''; });
            }
            function place(el) {
                var r = el.getBoundingClientRect();
                listEl.style.left = r.left + 'px';
                listEl.style.top = (r.bottom + 1) + 'px';
                listEl.style.width = Math.max(r.width, 140) + 'px';
            }
            function hide() {
                if (listEl) { listEl.style.display = 'none'; listEl.innerHTML = ''; }
                idx = -1;
            }
            function show(el) {
                input = el;
                var all = optsFor(el);
                if (!all.length) { hide(); return; }
                var q = (el.value || '').trim().toLowerCase();
                items = q ? all.filter(function (v) { return v.toLowerCase().indexOf(q) > -1; }) : all;
                if (!listEl) { listEl = document.createElement('div'); listEl.className = 'dlfox'; listEl.style.display = 'none'; document.body.appendChild(listEl); }
                listEl.innerHTML = '';
                if (!items.length) {
                    var n = document.createElement('div'); n.className = 'dlfox-none'; n.textContent = 'No matches';
                    listEl.appendChild(n);
                } else {
                    items.forEach(function (v, i) {
                        var d = document.createElement('div');
                        d.className = 'dlfox-item'; d.textContent = v; d.setAttribute('data-i', i);
                        d.addEventListener('mousedown', function (e) { e.preventDefault(); pick(v); });
                        listEl.appendChild(d);
                    });
                }
                place(el); listEl.style.display = 'block'; idx = -1;
            }
            function pick(v) {
                if (!input) return;
                input.value = v;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
                hide();
            }
            function hi() {
                Array.prototype.forEach.call(listEl.querySelectorAll('.dlfox-item'), function (el, i) {
                    el.classList.toggle('active', i === idx);
                });
                var a = listEl.querySelector('.dlfox-item.active');
                if (a) a.scrollIntoView({ block: 'nearest' });
            }
            function enhance(el) {
                if (el.__datalistEnh) return;
                var id = el.getAttribute('list');
                if (!id) return;
                if (TEXTY.indexOf((el.getAttribute('type') || '').toLowerCase()) === -1) return;
                el.__datalistEnh = true;
                el.__dlId = id;
                el.setAttribute('autocomplete', 'off');
                el.removeAttribute('list'); // suppress the un-stylable native popup; options still read via __dlId
                el.addEventListener('focus', function () { show(el); });
                el.addEventListener('mousedown', function () { show(el); });
                el.addEventListener('click', function () { show(el); });
                el.addEventListener('input', function () { show(el); });
                // Intentionally NO blur-hide: some browsers/OS combos fire a
                // transient blur right after the click, which made the popup
                // vanish instantly. We hide only on an outside mousedown,
                // Escape/Tab, or after picking an option.
                el.addEventListener('keydown', function (e) {
                    if (!listEl || listEl.style.display !== 'block') return;
                    if (e.key === 'ArrowDown') { e.preventDefault(); idx = Math.min(idx + 1, items.length - 1); hi(); }
                    else if (e.key === 'ArrowUp') { e.preventDefault(); idx = Math.max(idx - 1, 0); hi(); }
                    else if (e.key === 'Enter') { if (idx >= 0 && items[idx] != null) { e.preventDefault(); pick(items[idx]); } }
                    else if (e.key === 'Escape' || e.key === 'Tab') { hide(); }
                });
            }
            function scan(scope) {
                var root = scope || document;
                if (root.querySelectorAll) Array.prototype.forEach.call(root.querySelectorAll('input[list]'), enhance);
            }
            function boot() {
                scan(document);
                try {
                    new MutationObserver(function (ms) {
                        ms.forEach(function (m) {
                            Array.prototype.forEach.call(m.addedNodes || [], function (n) {
                                if (n && n.nodeType === 1) {
                                    if (n.matches && n.matches('input[list]')) enhance(n);
                                    scan(n);
                                }
                            });
                        });
                    }).observe(document.body, { childList: true, subtree: true });
                } catch (e) {}
            }
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
            else boot();
            document.addEventListener('mousedown', function (e) { if (listEl && listEl.style.display === 'block' && e.target !== input && !listEl.contains(e.target)) hide(); }, true);
            window.addEventListener('scroll', function () { if (listEl && listEl.style.display === 'block' && input) place(input); }, true);
            window.addEventListener('resize', function () { if (listEl && listEl.style.display === 'block' && input) place(input); });
            window.__datalistEnhScan = scan;
        })();
        </script>

        @stack('scripts')
    </body>
</html>