<div class="auth-shell auth-body">
    <section class="auth-card">
        <div class="brand-mark">EAC</div>
        <h1>Create your account</h1>
        <p class="muted">Register as a student to browse, reserve, and track bookstore orders.</p>
        <form method="post" action="<?= e(url('register')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="register">
            <div class="field"><label for="student_id">Student ID</label><input id="student_id" name="student_id" required maxlength="40" placeholder="Your student number"></div>
            <div class="field"><label for="name">Full Name</label><input id="name" name="name" required maxlength="120" autocomplete="name"></div>
            <div class="field"><label for="email">School Email</label><input id="email" type="email" name="email" required maxlength="190" autocomplete="email"></div>
            <div class="field"><label for="phone">Phone Number <span class="muted">(optional)</span></label><input id="phone" name="phone" maxlength="30" autocomplete="tel"></div>
            <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" required minlength="8" autocomplete="new-password"><span class="help-text">At least 8 characters.</span></div>
            <div class="field"><label for="confirm_password">Confirm Password</label><input id="confirm_password" type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></div>
            <button class="btn btn-primary" type="submit" style="width:100%">Create Account</button>
        </form>
        <p class="auth-switch">Already registered? <a href="<?= e(url('login')) ?>">Sign in</a></p>
    </section>
</div>
