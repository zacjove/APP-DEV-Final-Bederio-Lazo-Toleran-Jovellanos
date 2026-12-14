<div class="auth-shell auth-body">
    <section class="auth-brand-panel" aria-label="EAC Bookstore">
        <a class="brand" href="<?= e(url('login')) ?>"><span class="brand-mark crest-mark"><img src="assets/eac-logo.png" alt="Emilio Aguinaldo College crest" width="48" height="51"></span><span><strong>EAC Bookstore</strong><small>Emilio Aguinaldo College · Cavite</small></span></a>
        <div class="auth-brand-copy"><p class="auth-kicker">CAMPUS BOOKSTORE</p><h2>Your campus essentials,<br>one place.</h2><p>Browse books, uniforms and school supplies. Reserve what you need and pick it up at the bookstore.</p><div class="auth-rule"></div></div>
        <p class="auth-brand-note">Inventory Management &amp; Ordering System</p>
    </section>
    <section class="auth-card">
        <p class="eyebrow">Account access</p><h1>Welcome back</h1>
        <p class="muted">Sign in using your student ID or registered email address.</p>
        <form method="post" action="<?= e(url('login')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="login">
            <div class="field"><label for="identifier">Student ID or Email</label><input id="identifier" name="identifier" required autocomplete="username" placeholder="e.g. 2026-00001 or name@school.edu.ph"></div>
            <div class="field"><label for="password">Password</label><div class="password-field"><input id="password" type="password" name="password" required autocomplete="current-password"><button class="password-toggle" type="button" aria-label="Show password" aria-controls="password" aria-pressed="false"><?= ui_icon('eye') ?><span class="hidden-eye"><?= ui_icon('eye-off') ?></span></button></div></div>
            <button class="btn btn-primary auth-submit" type="submit">Sign In</button>
        </form>
        <p class="auth-switch">New student? <a href="<?= e(url('register')) ?>">Create an account</a></p>
    </section>
</div>
