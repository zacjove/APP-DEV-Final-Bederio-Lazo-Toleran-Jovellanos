<div class="auth-shell auth-body register-shell">
    <section class="auth-brand-panel" aria-label="EAC Bookstore">
        <a class="brand" href="<?= e(url('login')) ?>"><span class="brand-mark crest-mark"><img src="assets/eac-logo.png" alt="Emilio Aguinaldo College crest" width="48" height="51"></span><span><strong>EAC Bookstore</strong><small>Emilio Aguinaldo College · Cavite</small></span></a>
        <div class="auth-brand-copy"><p class="auth-kicker">STUDENT ACCESS</p><h2>Get ready for<br>your next semester.</h2><p>Create your student account to check stock, reserve your essentials, and track your orders.</p><div class="auth-rule"></div></div>
        <p class="auth-brand-note">Inventory Management &amp; Ordering System</p>
    </section>
    <section class="auth-card">
        <p class="eyebrow">Student registration</p><h1>Create your account</h1>
        <p class="muted">Register as a student to browse, reserve, and track bookstore orders.</p>
        <form method="post" action="<?= e(url('register')) ?>" data-password-form>
            <?= csrf_field() ?><input type="hidden" name="action" value="register">
            <div class="form-grid register-fields">
                <div class="field"><label for="student_id">Student ID</label><input id="student_id" name="student_id" required maxlength="40" placeholder="Your student number"></div>
                <div class="field"><label for="name">Full Name</label><input id="name" name="name" required maxlength="120" autocomplete="name" placeholder="Your full name"></div>
                <div class="field"><label for="email">School Email</label><input id="email" type="email" name="email" required maxlength="190" autocomplete="email" placeholder="Your school email"></div>
                <div class="field"><label for="phone">Phone Number <span class="muted">(optional)</span></label><input id="phone" name="phone" maxlength="30" autocomplete="tel" type="tel" placeholder="Your phone number"></div>
            </div>
            <?php $passwordLabel = 'Password'; $passwordId = 'password'; require __DIR__ . '/password_field.php'; ?>
            <div class="field"><label for="confirm_password">Confirm Password</label><div class="password-field"><input id="confirm_password" type="password" name="confirm_password" required minlength="7" autocomplete="new-password" placeholder="Re-enter your password"><button type="button" class="password-toggle" aria-label="Show password" aria-controls="confirm_password" aria-pressed="false"><?= ui_icon('eye') ?><span class="hidden-eye"><?= ui_icon('eye-off') ?></span></button></div><span class="help-text" data-password-match aria-live="polite"></span></div>
            <button class="btn btn-primary auth-submit" type="submit">Create Account</button>
        </form>
        <p class="auth-switch">Already registered? <a href="<?= e(url('login')) ?>">Sign in</a></p>
    </section>
</div>
