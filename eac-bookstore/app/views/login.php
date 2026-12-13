<div class="auth-shell auth-body">
    <section class="auth-card">
        <div class="brand-mark">EAC</div>
        <h1>Welcome back</h1>
        <p class="muted">Sign in using your student ID or registered email address.</p>
        <form method="post" action="<?= e(url('login')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="login">
            <div class="field"><label for="identifier">Student ID or Email</label><input id="identifier" name="identifier" required autocomplete="username" placeholder="e.g. 2026-00001 or name@school.edu.ph"></div>
            <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" required autocomplete="current-password"></div>
            <button class="btn btn-primary" type="submit" style="width:100%">Sign In</button>
        </form>
        <p class="auth-switch">New student? <a href="<?= e(url('register')) ?>">Create an account</a></p>
        <p class="help-text" style="text-align:center;margin-top:20px">For staff or administrator access, use the account provided by your system administrator.</p>
    </section>
</div>
