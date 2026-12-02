<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$title = 'Q2 — College Academic Community Portal · Shreyarth University';
$currentUser = current_user();

require __DIR__ . '/includes/header.php';
?>
<main id="main">
    <section class="hero">
        <div class="wrap hero-inner">
            <div class="hero-copy">
                <p class="eyebrow"><span></span> SHREYARTH UNIVERSITY · COMPUTER SCIENCE</p>
                <h1>Ask. Learn. Share.<br><em>Grow Together.</em></h1>
                <p class="intro">
                    Welcome to <strong>Q2 (College Academic Community Portal)</strong>, the exclusive academic Q&amp;A platform for the School of Computer Science at Shreyarth University. Ask questions, clarify coursework, share code solutions, and learn alongside your classmates.
                </p>

                <?= flash_render() ?>

                <div class="actions">
                    <?php if ($currentUser): ?>
                        <?php if ($currentUser['role'] === 'admin'): ?>
                            <a class="button primary" href="<?= e(path_to('admin/dashboard.php')) ?>">
                                <span>Go to Administrator Console</span>
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                        <?php else: ?>
                            <a class="button primary" href="<?= e(path_to('student/dashboard.php')) ?>">
                                <span>Go to Student Feed</span>
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                            <a class="button secondary" href="<?= e(path_to('student/ask-question.php')) ?>">
                                <span>+ Ask Question</span>
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <a class="button primary" href="<?= e(path_to('auth/register.php')) ?>">
                            <span>Create Student Account</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                        <a class="button secondary" href="<?= e(path_to('auth/login.php')) ?>">Student Log in</a>
                        <a class="button secondary" href="<?= e(path_to('admin/login.php')) ?>" style="font-size:12px;">Admin Sign In</a>
                    <?php endif; ?>
                </div>

                <p class="note">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg> 
                    Registration verified against official university roster records
                </p>
            </div>

            <div class="hero-art" aria-hidden="true">
                <div class="art-label"><i></i> A LOOK INSIDE Q2</div>
                <div class="question-preview">
                    <div class="preview-top">
                        <span class="avatar">A</span>
                        <div>
                            <b>Ananya Shah</b>
                            <small>B.Tech Computer Science · Semester 3</small>
                        </div>
                        <span class="tag">Database Management</span>
                    </div>
                    <strong>When should I use a JOIN instead of a correlated subquery?</strong>
                    <p>In SQL, both can produce identical results. How do you decide which makes more sense for query optimization?</p>
                    <div class="preview-bottom">
                        <span>▲ 18 Upvotes</span>
                        <span>2 Answers</span>
                    </div>
                </div>

                <div class="answer-preview">
                    <span class="answer-icon">✓</span>
                    <div>
                        <b>A classmate answered</b>
                        <small>Explicit JOINs allow the MySQL optimizer to index-merge table columns efficiently.</small>
                    </div>
                </div>

                <span class="art-caption">COLLEGE COMMUNITY PLATFORM · LIVE LOCAL RUNTIME</span>
            </div>
        </div>
    </section>

    <section class="wrap features" aria-labelledby="features-title">
        <p class="section-label">CAMPUS DESIGNED</p>
        <h2 id="features-title">Everything you need to excel in your coursework</h2>
        <div class="feature-grid">
            <article>
                <span class="feature-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M21 11a8 8 0 0 1-8 8H5l1.4-3.3A8 8 0 1 1 21 11Z"/><path d="M10 9a2 2 0 1 1 3 1.7c-.7.5-1 .9-1 1.8m0 2.5h.01"/></svg>
                </span>
                <h3>Ask Freely</h3>
                <p>Get unstuck on difficult programming errors, lab exercises, algorithm analysis, and concepts covered in lectures.</p>
            </article>

            <article>
                <span class="feature-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="m4 17 1-4L16 2l4 4L9 17l-5 1zm9-12 4 4M4 22h16"/></svg>
                </span>
                <h3>Share What You Know</h3>
                <p>Help peers with clean explanations and practical code examples. Build your academic reputation through upvotes.</p>
            </article>

            <article>
                <span class="feature-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M12 21s7-3 7-10V5l-7-3-7 3v6c0 7 7 10 7 10Z"/><path d="m9 11 2 2 4-4"/></svg>
                </span>
                <h3>Verified On-Campus</h3>
                <p>Exclusive to enrolled students at Shreyarth University. Sign-up requires verification against the official departmental roster.</p>
            </article>
        </div>
    </section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
