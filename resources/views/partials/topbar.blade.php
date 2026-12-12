{{--
    Topbar — slim header bar with:
    · Hamburger (mobile only)
    · Dynamic page title
    · Notification panel (real DB data via /api/notifications)
    · Admin profile dropdown
--}}
<header class="topbar" id="topbar" role="banner">

    {{-- Mobile hamburger --}}
    <button class="hamburger" id="hamburgerBtn"
            onclick="event.stopPropagation(); openSidebar()"
            aria-label="Open navigation menu"
            aria-expanded="false"
            aria-controls="sidebar">
        <i class="fa-solid fa-bars" aria-hidden="true"></i>
    </button>

    {{-- No mobile brand/logo in the header: hamburger + title left,
         notification and profile pinned to the right at equal height. --}}

    {{-- Current page title --}}
    <div class="topbar-title" id="topbarTitle">Dashboard</div>

    {{-- System-wide live search --}}
    <div class="topbar-search" id="topbarSearch">
        <button type="button" class="topbar-search-toggle" id="globalSearchToggle" aria-label="Toggle search" aria-expanded="false">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        </button>
        <div class="topbar-search-box" id="globalSearchBox">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" id="globalSearchInput" placeholder="Search products, suppliers, orders…"
                   autocomplete="off" aria-label="Search the system" aria-expanded="false" aria-controls="globalSearchResults">
            <div class="search-results global-search-results" id="globalSearchResults" hidden role="listbox" aria-label="Search results"></div>
        </div>
    </div>

    {{-- Right-side controls --}}
    <div class="topbar-controls" role="group" aria-label="Topbar actions">

        {{-- Notification button + panel --}}
        <div class="topbar-dropdown" id="notifDropdown">
            <button class="topbar-icon-btn"
                    id="notifBtn"
                    aria-label="Notifications"
                    aria-haspopup="true"
                    aria-expanded="false"
                    aria-controls="notifPanel"
                    onclick="toggleNotifPanel()">
                <i class="fa-solid fa-bell" aria-hidden="true"></i>
                <span class="notif-badge" id="notifBadge" hidden aria-live="polite" aria-atomic="true">0</span>
            </button>

            {{-- Notification panel --}}
            <div class="dropdown-panel" id="notifPanel" role="region" aria-label="Notifications" hidden>
                <div class="dropdown-panel-header">
                    <span class="dropdown-panel-title">Notifications</span>
                    <button class="dropdown-panel-close" onclick="closeNotifPanel()" aria-label="Close notifications">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="notif-list" id="notifList" role="list">
                    {{-- Populated by JS --}}
                    <div class="notif-empty" id="notifLoading">
                        <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                        <span>Loading…</span>
                    </div>
                </div>

                <div class="dropdown-panel-footer">
                    <button class="notif-view-all" onclick="showPage('notifications'); closeNotifPanel();">
                        View all notifications
                    </button>
                </div>
            </div>
        </div>

        {{-- Profile dropdown --}}
        <div class="topbar-dropdown" id="profileDropdown">
            <button class="topbar-profile-btn"
                    id="profileBtn"
                    aria-label="Account menu"
                    aria-haspopup="true"
                    aria-expanded="false"
                    aria-controls="profilePanel"
                    onclick="toggleProfilePanel()">
                <div class="topbar-avatar" aria-hidden="true">
                        @if (session('onepass_user.picture'))
                            <img src="{{ session('onepass_user.picture') }}" alt="" referrerpolicy="no-referrer">
                        @else
                            <i class="fa-solid fa-user"></i>
                        @endif
                </div>
                <span class="topbar-profile-name">{{ session('admin_name', 'ICS member') }}</span>
                <i class="fa-solid fa-chevron-down topbar-profile-caret" aria-hidden="true"></i>
            </button>

            {{-- Profile panel --}}
            <div class="dropdown-panel dropdown-panel-right" id="profilePanel" role="dialog" aria-label="Profile menu" hidden>
                <div class="dropdown-panel-header">
                    <span class="dropdown-panel-title">Account</span>
                    <button class="dropdown-panel-close" onclick="closeProfilePanel()" aria-label="Close profile menu">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>

                {{-- OnePass identity --}}
                <div class="profile-info">
                    <div class="profile-avatar-lg" aria-hidden="true">
                        @if (session('onepass_user.picture'))
                            <img src="{{ session('onepass_user.picture') }}" alt="" referrerpolicy="no-referrer">
                        @else
                            <i class="fa-solid fa-user-shield"></i>
                        @endif
                    </div>
                    <div class="profile-details">
                        <p class="profile-name">{{ session('admin_name', 'ICS member') }}</p>
                        <p class="profile-role">
                            <span class="role-badge">
                                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                                OnePass verified
                            </span>
                        </p>
                        <p class="profile-email">{{ session('admin_email') ?: 'ICS OnePass identity' }}</p>
                    </div>
                </div>

                <p class="profile-session-note">You’re signed in with your verified campus identity.</p>

                @if (!empty($onepassOperatorPermissions ?? []))
                    <div class="profile-operator">
                        <p class="profile-operator-title">
                            <i class="fa-solid fa-id-badge" aria-hidden="true"></i> Tool Operator
                        </p>
                        <div class="profile-operator-chips">
                            @foreach ($onepassOperatorPermissions as $permission)
                                <span class="badge badge-outline">{{ $permission }}</span>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="dropdown-panel-footer">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="profile-logout-btn" type="submit">
                            <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                            Sign Out
                        </button>
                    </form>
                </div>
            </div>
        </div>

    </div>{{-- /.topbar-controls --}}

</header>
