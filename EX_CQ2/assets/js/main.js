/**
 * Q2 (College Academic Community Portal) — Main Client-Side Scripts
 * Handles AJAX voting, bookmarking, and progressive enhancements.
 */

'use strict';

document.addEventListener('DOMContentLoaded', () => {
    // 1. Voting handlers
    document.querySelectorAll('.vote-btn').forEach(btn => {
        btn.addEventListener('click', async (e) => {
            e.preventDefault();
            const targetType = btn.dataset.type; // 'question' or 'answer'
            const targetId = btn.dataset.id;
            const value = btn.dataset.val; // '1' or '-1'
            const container = btn.closest('.vote-pill');
            const scoreEl = container.querySelector('.vote-score');
            const appBase = window.CQ2_BASE_URL || '../';

            try {
                const formData = new FormData();
                formData.append('target_type', targetType);
                formData.append('target_id', targetId);
                formData.append('value', value);

                const response = await fetch(`${appBase}student/vote.php`, {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });

                const data = await response.json();
                if (data.success) {
                    if (scoreEl) scoreEl.textContent = data.new_score;
                    container.querySelectorAll('.vote-btn').forEach(b => b.classList.remove('active-up'));
                    if (data.user_vote === 1) {
                        btn.classList.add('active-up');
                    }
                } else if (data.redirect) {
                    window.location.href = data.redirect;
                } else {
                    alert(data.message || 'Unable to register vote.');
                }
            } catch (err) {
                console.error('Vote failed:', err);
            }
        });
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
