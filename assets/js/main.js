/**
 * Q2 (College Academic Community Portal) — Main Client-Side Scripts
 * Handles AJAX voting, bookmarking, and progressive enhancements.
 */

'use strict';

document.addEventListener('DOMContentLoaded', () => {
    // Responsive navigation drawer
    const menuToggle = document.getElementById('mobileMenuToggle');
    const studentSidebar = document.querySelector('.app-sidebar-left');
    const adminSidebar = document.querySelector('.admin-sidebar');
    const navigationDrawer = studentSidebar || adminSidebar;
    let drawerBackdrop = null;

    if (navigationDrawer) {
        navigationDrawer.id = 'mobileNavigationDrawer';
        drawerBackdrop = document.createElement('button');
        drawerBackdrop.type = 'button';
        drawerBackdrop.className = 'mobile-drawer-backdrop';
        drawerBackdrop.setAttribute('aria-label', 'Close navigation menu');
        drawerBackdrop.hidden = true;
        document.body.appendChild(drawerBackdrop);
    }

    const closeMobileDrawer = () => {
        if (!navigationDrawer) return;
        navigationDrawer.classList.remove('open');
        document.body.classList.remove('drawer-open');
        if (drawerBackdrop) drawerBackdrop.hidden = true;
        if (menuToggle) {
            menuToggle.setAttribute('aria-expanded', 'false');
            menuToggle.setAttribute('aria-label', 'Open navigation menu');
        }
    };

    const openMobileDrawer = () => {
        if (!navigationDrawer) return;
        navigationDrawer.classList.add('open');
        document.body.classList.add('drawer-open');
        if (drawerBackdrop) drawerBackdrop.hidden = false;
        if (menuToggle) {
            menuToggle.setAttribute('aria-expanded', 'true');
            menuToggle.setAttribute('aria-label', 'Close navigation menu');
        }
    };

    menuToggle?.addEventListener('click', () => {
        navigationDrawer?.classList.contains('open') ? closeMobileDrawer() : openMobileDrawer();
    });
    drawerBackdrop?.addEventListener('click', closeMobileDrawer);
    navigationDrawer?.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMobileDrawer));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') closeMobileDrawer();
    });
    window.addEventListener('resize', () => {
        if (window.innerWidth >= 1024) closeMobileDrawer();
    });

    // Wrap standalone tables so they scroll horizontally inside the page.
    document.querySelectorAll('table').forEach(table => {
        if (table.closest('.table-responsive')) return;
        const wrapper = document.createElement('div');
        wrapper.className = 'table-responsive';
        table.parentNode.insertBefore(wrapper, table);
        wrapper.appendChild(table);
    });

    const notificationApi = () => `${window.CQ2_BASE_URL || '../'}student/notification-api.php`;
    const notificationBadge = document.getElementById('notificationUnreadBadge');
    const notificationList = document.getElementById('notificationDropdownList');
    async function refreshNotifications() {
        if (!notificationBadge || !notificationList) return;
        try {
            const response = await fetch(notificationApi(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await response.json();
            if (!data.success) return;
            notificationBadge.textContent = data.unread;
            notificationBadge.style.display = data.unread > 0 ? '' : 'none';
            if (data.notifications.length === 0) {
                notificationList.innerHTML = '<p style="padding:10px;color:var(--text-muted);font-size:13px;">No notifications yet.</p>';
                return;
            }
            notificationList.innerHTML = data.notifications.map(item => {
                const title = (item.title || 'Q2 Update').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
                const message = (item.message || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
                const link = item.related_url || 'student/notifications.php';
                return `<a href="${window.CQ2_BASE_URL || '../'}${link}" class="sidebar-link notification-dropdown-item" data-notification-id="${item.id}" style="display:block;padding:9px 10px;border-left:3px solid ${item.read_at ? 'transparent' : 'var(--primary)'};"><strong style="display:block;font-size:13px;">${title}</strong><span style="display:block;font-size:12px;color:var(--text-muted);">${message}</span></a>`;
            }).join('');
        } catch (err) {
            console.error('Notification refresh failed:', err);
        }
    }
    if (notificationBadge) {
        refreshNotifications();
        window.setInterval(refreshNotifications, 30000);
    }
    document.getElementById('markAllNotificationsRead')?.addEventListener('click', async () => {
        const formData = new FormData();
        formData.append('csrf_token', window.CQ2_CSRF_TOKEN || '');
        formData.append('action', 'mark_all_read');
        await fetch(notificationApi(), { method: 'POST', body: formData, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        refreshNotifications();
    });
    document.addEventListener('click', async event => {
        const link = event.target.closest('.notification-dropdown-item');
        if (!link) return;
        const formData = new FormData();
        formData.append('csrf_token', window.CQ2_CSRF_TOKEN || '');
        formData.append('action', 'mark_read');
        formData.append('id', link.dataset.notificationId || '0');
        await fetch(notificationApi(), { method: 'POST', body: formData, headers: { 'X-Requested-With': 'XMLHttpRequest' } }).catch(() => {});
    });

    document.querySelectorAll('.captcha-refresh').forEach(button => {
        button.addEventListener('click', () => {
            const image = document.getElementById(button.dataset.captchaTarget || '');
            const url = button.dataset.captchaUrl;
            if (image && url) {
                image.src = `${url}${url.includes('?') ? '&' : '?'}refresh=${Date.now()}`;
            }
        });
    });

    // Voting uses click (including touch-generated clicks) and locks each pill while saving.
    document.addEventListener('click', async event => {
        const btn = event.target.closest('.vote-btn');
        if (!btn) return;
        event.preventDefault();

        const container = btn.closest('.vote-pill');
        if (!container || container.dataset.pending === 'true') return;

        const buttons = Array.from(container.querySelectorAll('.vote-btn'));
        const scoreEl = container.querySelector('.vote-score');
        const appBase = (window.CQ2_BASE_URL || '../').replace(/\/+$/, '');
        const voteUrl = `${appBase}/student/vote.php`;
        const formData = new FormData();
        formData.append('target_type', btn.dataset.type || '');
        formData.append('target_id', btn.dataset.id || '');
        formData.append('value', btn.dataset.val || '');
        formData.append('csrf_token', window.CQ2_CSRF_TOKEN || '');
        container.dataset.pending = 'true';
        buttons.forEach(button => { button.disabled = true; });

        try {
            const response = await fetch(voteUrl, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await response.json();

            if (data.redirect) {
                window.location.href = data.redirect;
                return;
            }
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Vote could not be saved.');
            }

            if (scoreEl) scoreEl.textContent = String(data.new_score);
            buttons.forEach(button => {
                const active = Number(button.dataset.val) === Number(data.user_vote);
                button.classList.toggle('active-up', active && Number(button.dataset.val) === 1);
                button.classList.toggle('active-down', active && Number(button.dataset.val) === -1);
                button.setAttribute('aria-pressed', String(active));
            });
        } catch (error) {
            console.error('Vote failed:', error);
            window.alert(error.message || 'Vote could not be saved. Please try again.');
        } finally {
            delete container.dataset.pending;
            buttons.forEach(button => { button.disabled = false; });
        }
    });

    document.querySelectorAll('#answer_body').forEach(textarea => {
        const counter = document.getElementById('answerCharacterCounter');
        const form = textarea.form;
        const updateCounter = () => {
            if (counter) counter.textContent = `${Array.from(textarea.value).length}/300`;
            textarea.setCustomValidity('');
        };
        textarea.addEventListener('input', updateCounter);
        if (form) {
            form.addEventListener('submit', event => {
                if (textarea.value.trim() === '') {
                    textarea.setCustomValidity('Please enter an answer before posting.');
                    textarea.reportValidity();
                    event.preventDefault();
                }
            });
        }
        updateCounter();
    });

    // 2. Bookmark toggle handlers
    document.querySelectorAll('.bookmark-btn').forEach(btn => {
        btn.addEventListener('click', async (e) => {
            e.preventDefault();
            const questionId = btn.dataset.id;
            const appBase = window.CQ2_BASE_URL || '../';

            try {
                const formData = new FormData();
                formData.append('question_id', questionId);

                const response = await fetch(`${appBase}student/bookmark-toggle.php`, {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });

                const data = await response.json();
                if (data.success) {
                    if (data.bookmarked) {
                        btn.classList.add('active-bookmark');
                        btn.querySelector('.bm-text').textContent = 'Saved';
                    } else {
                        btn.classList.remove('active-bookmark');
                        btn.querySelector('.bm-text').textContent = 'Bookmark';
                    }
                } else if (data.redirect) {
                    window.location.href = data.redirect;
                } else {
                    alert(data.message || 'Unable to update bookmark.');
                }
            } catch (err) {
                console.error('Bookmark error:', err);
            }
        });
    });
});

/**
 * Global helper to prompt and submit a moderation report
 */
function reportContent(type, id) {
    const reason = prompt('Please describe why this content violates community guidelines:');
    if (!reason || reason.trim() === '') return;

    const appBase = window.CQ2_BASE_URL || '../';
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = `${appBase}student/report.php`;

    const typeInput = document.createElement('input');
    typeInput.type = 'hidden';
    typeInput.name = 'target_type';
    typeInput.value = type;

    const idInput = document.createElement('input');
    idInput.type = 'hidden';
    idInput.name = 'target_id';
    idInput.value = id;

    const reasonInput = document.createElement('input');
    reasonInput.type = 'hidden';
    reasonInput.name = 'reason';
    reasonInput.value = reason;

    form.appendChild(typeInput);
    form.appendChild(idInput);
    form.appendChild(reasonInput);
    document.body.appendChild(form);
    form.submit();
}
