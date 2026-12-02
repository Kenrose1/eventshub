<div class="account-page<?= $currentUser ? ' account-page--signed-in' : '' ?>" data-account-page data-after-sign-in="<?= esc($afterSignIn, 'attr') ?>">
  <section class="account-page__story" aria-labelledby="accountPageTitle"<?= $currentUser ? ' hidden' : '' ?>>
    <a class="account-page__brand" href="<?= esc($urls['home'], 'attr') ?>" aria-label="EventsHub home">
      <span class="brand__mark">
        <img src="<?= esc(base_url('images/eventshub-mark.svg'), 'attr') ?>" alt="" width="30" height="30">
      </span>
      <span><strong>EventsHub</strong><small>Event planning workspace</small></span>
    </a>
    <div class="account-page__message">
      <span class="eyebrow">Make space for great events</span>
      <h1 id="accountPageTitle">Your plans, all in one place.</h1>
      <p>Sign in to EventsHub or create an account to start planning.</p>
      <div class="account-page__preview" aria-hidden="true">
        <span class="account-page__preview-icon"><i data-lucide="calendar-check-2"></i></span>
        <span><strong>Campus Culture Night</strong><small>Event workspace · Team planning</small></span>
        <span class="badge badge--success">On track</span>
      </div>
    </div>
    <a class="account-page__back" href="<?= esc($urls['home'], 'attr') ?>"><i data-lucide="arrow-left"></i> Back to EventsHub</a>
  </section>

  <div class="account-page__form-side">
    <section class="account-card card" id="accountAuthCard" aria-labelledby="accountFormTitle"<?= $currentUser ? ' hidden' : '' ?>>
      <div class="account-card__heading">
        <span class="section-mini-title" id="accountModeLabel">Welcome back</span>
        <h2 id="accountFormTitle">Sign in</h2>
        <p id="accountFormSubtitle">Use your EventsHub account to continue.</p>
      </div>

      <form id="accountLoginForm" method="post" class="account-form">
        <label>Email address<input type="email" name="email" autocomplete="email" required placeholder="you@example.com"></label>
        <label>Password<input type="password" name="password" autocomplete="current-password" required placeholder="Enter your password"></label>
        <p class="account-card__switch"><button type="button" data-account-mode="reset">Forgot password?</button></p>
        <p class="account-form__error" id="accountLoginError" role="alert" hidden></p>
        <button class="btn btn--primary account-form__submit" type="submit">Sign in <i data-lucide="arrow-right"></i></button>
        <p class="request-progress" role="status"></p>
      </form>

      <form id="accountSignUpForm" method="post" class="account-form" hidden>
        <label>Your name<input type="text" name="name" autocomplete="name" required maxlength="80" placeholder="Alex Reyes"></label>
        <label>Email address<input type="email" name="email" autocomplete="email" required placeholder="you@example.com"></label>
        <label>Password<input type="password" name="password" autocomplete="new-password" minlength="8" required placeholder="At least 8 characters"></label>
        <p class="account-form__error" id="accountSignUpError" role="alert" hidden></p>
        <button class="btn btn--primary account-form__submit" type="submit">Create account <i data-lucide="arrow-right"></i></button>
        <p class="request-progress" role="status"></p>
      </form>

      <form id="accountResetRequestForm" method="post" class="account-form" hidden>
        <label>Email address<input type="email" name="email" autocomplete="email" maxlength="254" required placeholder="you@example.com"></label>
        <p class="account-form__error" role="alert" hidden></p>
        <button class="btn btn--primary account-form__submit" type="submit">Send reset code</button>
        <p class="request-progress" role="status"></p>
      </form>

      <form id="accountResetPasswordForm" method="post" class="account-form" hidden>
        <label>New password<input type="password" name="newPassword" autocomplete="new-password" minlength="8" required></label>
        <label>Confirm new password<input type="password" name="confirmPassword" autocomplete="new-password" minlength="8" required></label>
        <p class="account-form__error" role="alert" hidden></p>
        <button class="btn btn--primary account-form__submit" type="submit">Save new password</button>
        <p class="request-progress" role="status"></p>
      </form>

      <p id="accountResetNotice" class="muted" role="status" hidden></p>
      <p class="account-card__switch" id="accountModeSwitch">New to EventsHub? <button type="button" data-account-mode="signup">Create an account</button></p>
    </section>

    <section class="account-card account-verification card" id="accountVerificationCard" aria-labelledby="verificationTitle" hidden>
      <div class="account-card__heading">
        <h2 id="verificationTitle">Verify your email</h2>
        <p id="verificationInstructions">Enter the 4-digit code sent to <strong id="verificationEmail"></strong>.</p>
        <p id="resetCodeInstructions" hidden>If this email is linked to a verified account, we’ve sent a 4-digit code. Enter it below.</p>
      </div>
      <form id="accountVerificationForm" class="account-form" method="post">
        <div class="account-code">
          <label class="sr-only" for="verificationCode">Verification code</label>
          <input class="account-code__input" id="verificationCode" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{4}" aria-describedby="verificationInstructions verificationExpiry" required>
          <?php for ($digit = 0; $digit < 4; $digit++): ?>
            <span class="account-code__cell" aria-hidden="true"></span>
          <?php endfor; ?>
        </div>
        <p class="badge account-verification__expiry" id="verificationExpiry"></p>
        <p class="account-form__error" id="verificationError" role="alert" hidden></p>
        <button type="submit" class="btn btn--primary account-verification__continue">Continue</button>
        <p class="account-card__switch account-verification__resend">
          Didn’t receive a code? <button type="button" id="verificationResend">Resend code</button>
        </p>
        <p class="request-progress" role="status"></p>
      </form>
      <p class="account-card__switch"><button type="button" id="verificationCancel">Go back</button></p>
    </section>

    <section class="account-settings" id="accountProfileCard" aria-labelledby="accountSettingsTitle" hidden>
      <h1 class="page-title" id="accountSettingsTitle">Account settings</h1>
      <div class="account-settings__layout">
        <nav class="card account-settings__nav" aria-label="Account settings">
          <a href="<?= esc($urls['account'], 'attr') ?>"<?= $passwordSettings ? '' : ' aria-current="page"' ?>><i data-lucide="user-round" aria-hidden="true"></i> Profile settings</a>
          <a href="<?= esc($urls['account'] . '?section=password', 'attr') ?>"<?= $passwordSettings ? ' aria-current="page"' : '' ?>><i data-lucide="lock-keyhole" aria-hidden="true"></i> Password</a>
        </nav>

        <section class="card account-settings__panel" aria-labelledby="accountProfileTitle"<?= $passwordSettings ? ' hidden' : '' ?>>
          <h2 id="accountProfileTitle">Profile settings</h2>
          <div class="account-settings__photo">
            <span class="account-profile__avatar" id="accountProfileAvatar" aria-hidden="true">EH</span>
            <div class="account-settings__photo-controls">
              <div class="account-settings__photo-actions">
                <input type="file" id="accountPhotoInput" accept="image/jpeg,image/png,image/webp" hidden>
                <button class="btn btn--primary" id="accountUploadPhoto" type="button" aria-describedby="accountPhotoHint">Upload photo</button>
                <button class="btn btn--secondary" id="accountRemovePhoto" type="button" hidden>Remove photo</button>
              </div>
              <p class="muted" id="accountPhotoHint">JPEG, PNG, or WebP, up to 5 MB.</p>
              <p class="account-form__error" id="accountPhotoError" role="alert" hidden></p>
            </div>
          </div>
          <form id="accountProfileForm" method="post" class="account-form account-settings__fields">
            <label>Full name<input type="text" name="name" autocomplete="name" required maxlength="80"></label>
            <label>Gender (optional)<input type="text" name="gender" maxlength="80"></label>
            <label class="account-settings__wide">Email address
              <input type="email" name="email" autocomplete="email" required maxlength="254" aria-describedby="accountEmailHint">
              <span class="account-form__hint" id="accountEmailHint">A new email address requires a four-digit verification code.</span>
            </label>
            <p class="account-form__error account-settings__wide" id="accountProfileError" role="alert" hidden></p>
            <button class="btn btn--primary account-settings__wide" type="submit">Save changes</button>
            <p class="request-progress account-settings__wide" role="status"></p>
          </form>
        </section>

        <section class="card account-settings__panel" aria-labelledby="accountPasswordTitle"<?= $passwordSettings ? '' : ' hidden' ?>>
          <h2 id="accountPasswordTitle">Password</h2>
          <form id="accountPasswordForm" method="post" class="account-form account-settings__password">
            <label>Current password<input type="password" name="currentPassword" autocomplete="current-password" required placeholder="Enter your current password"></label>
            <label>New password<input type="password" name="newPassword" autocomplete="new-password" minlength="8" required placeholder="At least 8 characters"></label>
            <p class="account-form__error" id="accountPasswordError" role="alert" hidden></p>
            <button class="btn btn--primary" type="submit">Update password</button>
          </form>
        </section>
      </div>
    </section>

  </div>
</div>
