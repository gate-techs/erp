<!-- Notifications Bell -->
<li class="nav-item dropdown" id="navNotifications">
    <a class="nav-link dropdown-toggle hide-arrow btn-nav-circle position-relative" href="javascript:void(0);"
        data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
        title="{{ __('Notifications') }}" aria-label="{{ __('Notifications') }}">
        <i class="icon-base bx bx-bell fs-4"></i>
        <span id="navNotificationsCount"
            class="badge rounded-pill bg-danger position-absolute d-none"
            style="font-size: 10px; top: -6px; inset-inline-end: -6px;"></span>
    </a>
    <div class="dropdown-menu dropdown-menu-end shadow-lg p-0" style="width: 340px; max-width: 92vw;">
        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
            <h6 class="mb-0 fw-bold">{{ __('Notifications') }}</h6>
            <button type="button" class="btn btn-sm btn-link p-0" id="navNotificationsReadAll">{{ __('Mark all as read') }}</button>
        </div>
        <div id="navNotificationsList" style="max-height: 380px; overflow-y: auto;"></div>
        <a class="d-block text-center py-2 border-top small fw-semibold" href="{{ route('notifications.index') }}">{{ __('View all notifications') }}</a>
    </div>
</li>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const list = document.getElementById('navNotificationsList');
        const badge = document.getElementById('navNotificationsCount');
        const latestUrl = @json(route('notifications.latest'));
        const readUrl = @json(route('notifications.read', ['id' => '__ID__']));
        const readAllUrl = @json(route('notifications.read-all'));
        const emptyText = @json(__('No notifications yet.'));

        function post(url) {
            return fetch(url, {
                method: 'POST',
                keepalive: true,
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                }
            });
        }

        // Only follow links that stay inside the system
        function safeUrl(value) {
            if (!value) return null;
            try {
                const url = new URL(value, window.location.origin);
                return url.origin === window.location.origin ? url.href : null;
            } catch (e) {
                return null;
            }
        }

        function el(tag, className, text) {
            const node = document.createElement(tag);
            node.className = className;
            if (text) node.textContent = text;
            return node;
        }

        function render(data) {
            badge.textContent = data.unread > 99 ? '99+' : data.unread;
            badge.classList.toggle('d-none', !data.unread);
            list.replaceChildren();

            if (!data.items.length) {
                list.appendChild(el('div', 'text-center text-muted small py-4', emptyText));
                return;
            }

            data.items.forEach(function (item) {
                const row = el('a', 'd-block px-3 py-2 border-bottom text-body');
                if (!item.is_read) row.style.backgroundColor = 'rgba(var(--bs-primary-rgb), 0.05)';
                row.href = safeUrl(item.action_url) || 'javascript:void(0);';
                row.appendChild(el('div', 'fw-semibold small', item.title));
                row.appendChild(el('div', 'small text-muted text-wrap', item.message));
                row.appendChild(el('small', 'text-muted', item.time));
                row.addEventListener('click', function () {
                    if (item.is_read) return;
                    item.is_read = true;
                    post(readUrl.replace('__ID__', encodeURIComponent(item.id))).then(load).catch(function () {});
                });
                list.appendChild(row);
            });
        }

        function load() {
            return fetch(latestUrl, { headers: { 'Accept': 'application/json' } })
                .then(function (res) { return res.ok ? res.json() : null; })
                .then(function (data) { if (data) render(data); })
                .catch(function () {});
        }

        document.getElementById('navNotificationsReadAll').addEventListener('click', function () {
            post(readAllUrl).then(load).catch(function () {});
        });
        document.getElementById('navNotifications').addEventListener('show.bs.dropdown', load);

        load();
        setInterval(function () { if (!document.hidden) load(); }, 60000);
    });
</script>
<!--/ Notifications Bell -->
