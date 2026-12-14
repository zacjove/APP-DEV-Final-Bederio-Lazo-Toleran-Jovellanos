<?php // Shared creation field: registration and staff/admin account creation. ?>
<div class="field strength-field">
    <label for="<?= e($passwordId) ?>"><?= e($passwordLabel) ?></label>
    <div class="password-field"><input id="<?= e($passwordId) ?>" type="password" name="password" required minlength="7" autocomplete="new-password" data-new-password aria-describedby="<?= e($passwordId) ?>-hint <?= e($passwordId) ?>-strength" placeholder="Create a secure password"><button type="button" class="password-toggle" aria-label="Show password" aria-controls="<?= e($passwordId) ?>" aria-pressed="false"><?= ui_icon('eye') ?><span class="hidden-eye"><?= ui_icon('eye-off') ?></span></button></div>
    <div class="strength-meter" data-strength="empty"><div class="strength-bars" aria-hidden="true"><span></span><span></span><span></span></div><span id="<?= e($passwordId) ?>-strength" data-strength-label aria-live="polite">Password strength</span></div>
    <span id="<?= e($passwordId) ?>-hint" class="help-text">Minimum of 7 characters. Use uppercase and lowercase letters, numbers, and symbols. Longer passwords can use fewer character types.</span>
</div>
