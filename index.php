<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/branding.php';

$collegeBranding = current_college_branding();
$hasCollegeBranding = $collegeBranding['configured'];
$title = $hasCollegeBranding
    ? 'Q2 - College Academic Community Portal · ' . $collegeBranding['name']
    : 'Q2 - College Academic Community Portal';
$currentUser = current_user();

require __DIR__ . '/includes/header.php';
?>
<main id="main">
    <section class="hero">
        <div class="wrap hero-inner">
            <div class="hero-copy">
                <p class="eyebrow"><span></span>
                    <?php if ($hasCollegeBranding): ?>
                        <?= e($collegeBranding['name']) ?><?= $collegeBranding['department_name'] !== '' ? ' · ' . e($collegeBranding['department_name']) : '' ?>
                    <?php else: ?>
                        Q2 · COLLEGE ACADEMIC COMMUNITY
                    <?php endif; ?>
                </p>
                <h1>Ask. Learn. Share.<br><em>Grow Together.</em></h1>
                <p class="intro">
                    <?php if ($hasCollegeBranding): ?>
                        Welcome to <strong>Q2</strong> at <strong><?= e($collegeBranding['name']) ?></strong>. Ask questions, clarify coursework, share explanations, and learn alongside your academic community.
                    <?php else: ?>
                        <strong>Q2 - College Academic Community Portal</strong> is a place for students and faculty to ask questions, share explanations, and learn together.
                    <?php endif; ?>
                </p>

                <?= flash_render() ?>

                <div class="actions">
                    <?php if ($currentUser): ?>
                        <?php if ($currentUser['role'] === 'college_head'): ?>
                            <a class="button primary" href="<?= e(path_to('college-head/dashboard.php')) ?>">
                                <span>Go to College Dashboard</span>
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                        <?php elseif ($currentUser['role'] === 'admin'): ?>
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
                        <a class="button secondary" href="<?= e(path_to('college-registration.php')) ?>" style="font-size:12px;">Register a College</a>
                    <?php endif; ?>
                </div>

                <p class="note">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg> 
                    Registration is verified against the appropriate college roster
                </p>
            </div>

            <div class="hero-art" aria-label="Q2 campus preview featuring coursework topics and verified student community">
                <section class="campus-preview-card" aria-labelledby="campus-preview-title">
                    <div class="campus-preview-heading">
                        <div>
                            <span class="campus-preview-kicker">A LOOK INSIDE Q2</span>
                            <h2 id="campus-preview-title">Your campus, sharing knowledge.</h2>
                        </div>
                        <span class="campus-preview-mark" aria-hidden="true">Q2</span>
                    </div>

                    <div class="campus-preview-topics" aria-label="Sample coursework topics">
                        <a class="campus-topic-card" href="<?= e(path_to('student/categories.php')) ?>">
                            <span class="campus-topic-icon campus-topic-database" aria-hidden="true">DB</span>
                            <span><strong>DBMS &amp; SQL</strong><small>Queries, joins, schema design</small></span>
                            <span class="campus-topic-arrow" aria-hidden="true">&rarr;</span>
                        </a>
                        <a class="campus-topic-card" href="<?= e(path_to('student/categories.php')) ?>">
                            <span class="campus-topic-icon campus-topic-structures" aria-hidden="true">{ }</span>
                            <span><strong>Data Structures</strong><small>Algorithms, trees, complexity</small></span>
                            <span class="campus-topic-arrow" aria-hidden="true">&rarr;</span>
                        </a>
                        <a class="campus-topic-card" href="<?= e(path_to('student/search.php')) ?>">
                            <span class="campus-topic-icon campus-topic-labs" aria-hidden="true">&lt;/&gt;</span>
                            <span><strong>Lab Debugging</strong><small>Work through code together</small></span>
                            <span class="campus-topic-arrow" aria-hidden="true">&rarr;</span>
                        </a>
                    </div>

                    <div class="campus-preview-footer">
                        <span class="campus-verified-icon" aria-hidden="true">✓</span>
                        <span><strong>Academic community</strong><small><?= $hasCollegeBranding ? 'Built for ' . e($collegeBranding['name']) : 'Built for colleges and universities' ?></small></span>
                        <span class="campus-preview-pill">Learn together</span>
                    </div>
                </section>
            </div>
        </div>
    </section>

    <section class="wrap features" aria-labelledby="features-title">
        <p class="section-label">COLLEGE-READY</p>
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
                <p>Designed for academic communities. Sign-up can be verified against each participating college's official roster.</p>
            </article>
        </div>
    </section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
