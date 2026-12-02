/* ========================================================================
   Account forms backed by the EventsHub account service.
   ======================================================================== */

(function (global) {
  'use strict';

  var EP = global.EP = global.EP || {};

  function init(root) {
    if (!root) return;
    var account = EP.account;
    var loginForm = root.querySelector('#accountLoginForm');
    var signupForm = root.querySelector('#accountSignUpForm');
    var profileForm = root.querySelector('#accountProfileForm');
    var passwordForm = root.querySelector('#accountPasswordForm');
    var resetRequestForm = root.querySelector('#accountResetRequestForm');
    var resetPasswordForm = root.querySelector('#accountResetPasswordForm');
    var resetNotice = root.querySelector('#accountResetNotice');
    var authCard = root.querySelector('#accountAuthCard');
    var profileCard = root.querySelector('#accountProfileCard');
    var profileAvatar = root.querySelector('#accountProfileAvatar');
    var photoInput = root.querySelector('#accountPhotoInput');
    var uploadPhoto = root.querySelector('#accountUploadPhoto');
    var removePhoto = root.querySelector('#accountRemovePhoto');
    var photoError = root.querySelector('#accountPhotoError');
    var verificationCard = root.querySelector('#accountVerificationCard');
    var verificationForm = root.querySelector('#accountVerificationForm');
    var verificationEmail = root.querySelector('#verificationEmail');
    var verificationTitle = root.querySelector('#verificationTitle');
    var verificationInstructions = root.querySelector('#verificationInstructions');
    var resetCodeInstructions = root.querySelector('#resetCodeInstructions');
    var verificationError = root.querySelector('#verificationError');
    var verificationExpiry = root.querySelector('#verificationExpiry');
    var resend = root.querySelector('#verificationResend');
    var cancel = root.querySelector('#verificationCancel');
    var verify = verificationForm.querySelector('[type="submit"]');
    var code = verificationForm.elements.code;
    var codeCells = Array.from(verificationForm.querySelectorAll('.account-code__cell'));
    var challenge = null;
    var purpose = null;
    var expiresAt = 0;
    var retryAt = 0;
    var timer = null;
    var busy = false;
    var sendingCode = 'Sending your verification code…';
    var switchLine = root.querySelector('#accountModeSwitch');
    var modeLabel = root.querySelector('#accountModeLabel');
    var title = root.querySelector('#accountFormTitle');
    var subtitle = root.querySelector('#accountFormSubtitle');
    var next = root.querySelector('[data-account-page]').dataset.afterSignIn;

    function showMode(mode) {
      var signup = mode === 'signup';
      var requestingReset = mode === 'reset';
      var changingPassword = mode === 'new-password';
      loginForm.hidden = mode !== 'login';
      signupForm.hidden = !signup;
      resetRequestForm.hidden = !requestingReset;
      resetPasswordForm.hidden = !changingPassword;
      resetNotice.hidden = true;
      modeLabel.textContent = requestingReset || changingPassword ? 'Account recovery' : signup ? 'Get started' : 'Welcome back';
      title.textContent = requestingReset ? 'Forgot your password?' : changingPassword ? 'Choose a new password' :
        signup ? 'Create your account' : 'Sign in';
      subtitle.textContent = requestingReset ? 'Enter your account email to request a reset code.' :
        changingPassword ? 'Use a password between 8 and 128 characters.' :
        signup ? 'Create your EventsHub account.' : 'Use your EventsHub account to continue.';
      switchLine.innerHTML = requestingReset || changingPassword
        ? '<button type="button" data-account-mode="login">Back to sign in</button>'
        : signup
        ? 'Already have an account? <button type="button" data-account-mode="login">Sign in</button>'
        : 'New to EventsHub? <button type="button" data-account-mode="signup">Create an account</button>';
      root.querySelectorAll('.account-form__error').forEach(function (error) { error.hidden = true; error.textContent = ''; });
      if (EP.ui) EP.ui.hydrateIcons(root);
    }

    function showProfile(user) {
      authCard.hidden = true;
      profileCard.hidden = false;
      profileForm.elements.name.value = user.name;
      profileForm.elements.email.value = user.email;
      profileForm.elements.gender.value = user.gender ?? '';
      showPhoto(user);
    }

    function showPhoto(user) {
      EP.ui.renderAvatar(profileAvatar, user);
      EP.ui.renderAccountAvatar(user);
      removePhoto.hidden = !user.photoUrl;
    }

    async function changePhoto(file) {
      uploadPhoto.disabled = true;
      removePhoto.disabled = true;
      showError(photoError);
      var result = file ? await account.uploadPhoto(file) : await account.removePhoto();
      uploadPhoto.disabled = false;
      removePhoto.disabled = false;
      if (!result.ok) {
        showError(photoError, result.error);
        return;
      }
      showPhoto(result.user);
      if (!file) uploadPhoto.focus();
      EP.ui.toast(file ? 'Your profile photo has been updated' : 'Your profile photo has been removed');
    }

    function showError(target, message) {
      target.textContent = message || '';
      target.hidden = !message;
    }

    function formatCountdown(seconds) {
      return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
    }

    function renderCode() {
      var start = code.selectionStart;
      var end = code.selectionEnd;
      var current = Math.min(start, codeCells.length - 1);
      codeCells.forEach(function (cell, index) {
        cell.textContent = code.value[index] || '';
        cell.classList.toggle('is-current', index === current);
        cell.classList.toggle('is-selected', index >= start && index < end);
      });
    }

    function updateVerificationControls() {
      var now = Date.now();
      var secondsLeft = Math.max(0, Math.ceil((expiresAt - now) / 1000));
      var wait = Math.max(0, Math.ceil((retryAt - now) / 1000));
      verify.disabled = busy || !challenge || !secondsLeft || code.value.length !== codeCells.length;
      resend.disabled = busy || !challenge || wait > 0;
      cancel.disabled = busy;
      verificationExpiry.textContent = secondsLeft
        ? 'Code expires in ' + formatCountdown(secondsLeft)
        : challenge ? 'Request a new code to continue.' : 'Go back to start again.';
      verificationExpiry.classList.toggle('badge--success', secondsLeft > 0);
      resend.textContent = wait > 0 ? 'Resend in ' + formatCountdown(wait) : 'Resend code';
    }

    function setChallenge(value) {
      challenge = value;
      if (value) {
        purpose = value.purpose;
        verificationEmail.textContent = value.email;
      }
      expiresAt = Date.now() + (value ? value.expiresIn * 1000 : 0);
      retryAt = Date.now() + (value ? value.retryAfter * 1000 : 0);
      updateVerificationControls();
    }

    function showVerification(result) {
      var resetting = result.verification.purpose === 'reset';
      verificationTitle.textContent = resetting ? 'Enter your reset code' : 'Verify your email';
      verificationInstructions.hidden = resetting;
      resetCodeInstructions.hidden = !resetting;
      code.setAttribute('aria-describedby', (resetting ? 'resetCodeInstructions' : 'verificationInstructions') + ' verificationExpiry');
      authCard.hidden = true;
      profileCard.hidden = true;
      verificationCard.hidden = false;
      code.value = '';
      setChallenge(result.verification);
      showError(verificationError, result.error);
      code.focus();
      renderCode();
      if (timer === null) timer = global.setInterval(updateVerificationControls, 500);
    }

    function showNewPassword(reset) {
      closeVerification();
      challenge = reset;
      showMode('new-password');
      resetPasswordForm.elements.newPassword.focus();
    }

    function closeVerification() {
      global.clearInterval(timer);
      timer = null;
      challenge = null;
      verificationCard.hidden = true;
      var user = account.getCurrentUserSync();
      if (user) showProfile(user);
      else {
        authCard.hidden = false;
        showMode(purpose === 'signup' ? 'signup' : 'login');
      }
    }

    function handleAccountResult(result, error, saved) {
      if (result.verification) {
        showError(error);
        showVerification(result);
        return;
      }
      showError(error, result.error);
      if (result.ok) saved(result.user);
    }

    async function submitWithProgress(form, error, message, request) {
      var button = form.querySelector('[type="submit"]');
      var progress = form.querySelector('.request-progress');
      var modeButton = switchLine.querySelector('[data-account-mode]');
      busy = button.disabled = modeButton.disabled = true;
      showError(error);
      progress.textContent = message;
      try {
        return await request();
      } finally {
        progress.textContent = '';
        busy = button.disabled = modeButton.disabled = false;
      }
    }

    code.addEventListener('input', function () {
      var digits = code.value.replace(/[^0-9]/g, '').slice(0, codeCells.length);
      if (code.value !== digits) {
        var caret = code.value.slice(0, code.selectionStart).replace(/[^0-9]/g, '').length;
        code.value = digits;
        code.setSelectionRange(caret, caret);
      }
      renderCode();
      updateVerificationControls();
    });
    document.addEventListener('selectionchange', function () {
      if (document.activeElement === code) renderCode();
    });
    code.addEventListener('click', function (event) {
      if (event.detail !== 1 || code.selectionStart !== code.selectionEnd) return;
      var index = codeCells.findIndex(function (cell) {
        return event.clientX <= cell.getBoundingClientRect().right;
      });
      var digit = index < 0 ? code.value.length : Math.min(index, code.value.length);
      code.setSelectionRange(digit, digit + 1);
      renderCode();
    });

    verificationForm.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (verify.disabled) return;
      busy = true;
      updateVerificationControls();
      var resetting = purpose === 'reset';
      var result = resetting ? await account.passwordReset('verify', { id: challenge.id, code: code.value }) :
        await account.verifyEmail(challenge.id, code.value);
      busy = false;
      if (resetting && result.reset?.verified) {
        showNewPassword(result.reset);
        return;
      }
      if (result.ok) {
        if (purpose === 'profile') {
          closeVerification();
          EP.ui.toast('Your email and profile have been updated');
        } else {
          global.location.assign(next);
        }
        return;
      }
      if ('verification' in result) setChallenge(result.verification);
      if ('reset' in result) setChallenge(result.reset);
      showError(verificationError, result.error);
      updateVerificationControls();
      code.focus();
      code.select();
      renderCode();
    });

    resend.addEventListener('click', async function () {
      if (resend.disabled) return;
      var progress = verificationForm.querySelector('.request-progress');
      busy = true;
      updateVerificationControls();
      showError(verificationError);
      progress.textContent = sendingCode;
      var result;
      try {
        result = purpose === 'reset' ? await account.passwordReset('resend', { id: challenge.id }) :
          await account.resendCode(challenge.id);
      } finally {
        progress.textContent = '';
        busy = false;
        updateVerificationControls();
      }
      if (result.ok) {
        showVerification(purpose === 'reset' ? { verification: result.reset } : result);
        if (purpose !== 'reset') EP.ui.toast('A new verification code was sent');
        return;
      }
      if ('verification' in result) setChallenge(result.verification);
      if ('reset' in result) setChallenge(result.reset);
      showError(verificationError, result.error);
      updateVerificationControls();
    });

    cancel.addEventListener('click', async function () {
      if (cancel.disabled) return;
      if (challenge) {
        busy = true;
        updateVerificationControls();
        var result = purpose === 'reset' ? await account.passwordReset('cancel', { id: challenge.id }) :
          await account.cancelVerification(challenge.id);
        busy = false;
        if (!result.ok && !('verification' in result && !result.verification) && !('reset' in result && !result.reset)) {
          if ('verification' in result) setChallenge(result.verification);
          showError(verificationError, result.error);
          updateVerificationControls();
          return;
        }
      }
      closeVerification();
    });

    root.addEventListener('click', async function (event) {
      var modeButton = event.target.closest('[data-account-mode]');
      if (!modeButton || busy) return;
      var mode = modeButton.dataset.accountMode;
      if (mode === 'reset') {
        resetRequestForm.elements.email.value = loginForm.elements.email.value;
        loginForm.elements.password.value = '';
      }
      if (!resetPasswordForm.hidden) {
        busy = modeButton.disabled = true;
        var result = await account.passwordReset('cancel', { id: challenge.id });
        busy = modeButton.disabled = false;
        if (!result.ok && !('reset' in result && !result.reset)) {
          showError(resetPasswordForm.querySelector('.account-form__error'), result.error);
          return;
        }
        resetPasswordForm.reset();
        challenge = null;
      }
      showMode(mode);
      if (mode === 'reset') resetRequestForm.elements.email.focus();
    });

    resetRequestForm.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (busy) return;
      var error = resetRequestForm.querySelector('.account-form__error');
      var email = resetRequestForm.elements.email.value;
      var result = await submitWithProgress(resetRequestForm, error, 'Requesting a reset code…', function () {
        return account.passwordReset('request', { email: email });
      });
      if (result.reset?.verified && result.reset.email === email.trim().toLowerCase()) showNewPassword(result.reset);
      else if (result.reset?.email === email.trim().toLowerCase()) {
        showVerification({ verification: result.reset, error: result.error });
      } else showError(error, result.error);
    });

    resetPasswordForm.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (busy || !challenge) return;
      var error = resetPasswordForm.querySelector('.account-form__error');
      var data = new FormData(resetPasswordForm);
      var result = await submitWithProgress(resetPasswordForm, error, 'Saving your new password…', function () {
        return account.passwordReset('complete', {
          id: challenge.id, newPassword: data.get('newPassword'), confirmPassword: data.get('confirmPassword')
        });
      });
      if (!result.ok) {
        if ('reset' in result && !result.reset) {
          resetPasswordForm.reset();
          challenge = null;
          showMode('reset');
          error = resetRequestForm.querySelector('.account-form__error');
          resetRequestForm.elements.email.focus();
        }
        showError(error, result.error);
        return;
      }
      loginForm.reset();
      loginForm.elements.email.value = challenge.email;
      resetPasswordForm.reset();
      challenge = null;
      showMode('login');
      resetNotice.textContent = 'Your password has been reset. Sign in with your new password.';
      resetNotice.hidden = false;
      loginForm.elements.password.focus();
    });

    loginForm.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (busy) return;
      var data = new FormData(loginForm);
      var error = root.querySelector('#accountLoginError');
      var result = await submitWithProgress(loginForm, error,
        'Signing in… If your email needs verification, we’ll send you a code.',
        function () { return account.login({ email: data.get('email'), password: data.get('password') }); });
      if (result.verification) loginForm.elements.password.value = '';
      handleAccountResult(result, error, function (user) {
        loginForm.reset();
        if (EP.ui) EP.ui.toast('Welcome back, ' + user.name);
        global.location.assign(next);
      });
    });

    signupForm.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (busy) return;
      var data = new FormData(signupForm);
      var error = root.querySelector('#accountSignUpError');
      var result = await submitWithProgress(signupForm, error, sendingCode, function () {
        return account.signUp({ name: data.get('name'), email: data.get('email'), password: data.get('password') });
      });
      if (result.verification) signupForm.elements.password.value = '';
      handleAccountResult(result, error, function () { global.location.assign(next); });
    });

    uploadPhoto.addEventListener('click', function () { photoInput.click(); });
    photoInput.addEventListener('change', function () {
      var file = photoInput.files[0];
      photoInput.value = '';
      if (file) changePhoto(file);
    });
    removePhoto.addEventListener('click', function () { changePhoto(); });

    profileForm.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (busy) return;
      var data = new FormData(profileForm);
      var error = root.querySelector('#accountProfileError');
      var email = data.get('email');
      var changingEmail = email.trim().toLowerCase() !== account.getCurrentUserSync()?.email.toLowerCase();
      var result = await submitWithProgress(profileForm, error, changingEmail ? sendingCode : 'Saving your profile…', function () {
        return account.updateProfile({ name: data.get('name'), email: email, gender: data.get('gender') });
      });
      handleAccountResult(result, error, function (user) {
        showProfile(user);
        if (EP.ui) EP.ui.toast('Your profile has been updated');
      });
    });

    passwordForm.addEventListener('submit', function (event) {
      event.preventDefault();
      var data = new FormData(passwordForm);
      var error = root.querySelector('#accountPasswordError');
      account.changePassword({ currentPassword: data.get('currentPassword'), newPassword: data.get('newPassword') }).then(function (result) {
        if (!result.ok) { error.textContent = result.error; error.hidden = false; return; }
        passwordForm.reset();
        error.textContent = '';
        error.hidden = true;
        if (EP.ui) EP.ui.toast('Your password has been updated');
      });
    });

    showMode('login');
    var user = account.getCurrentUserSync();
    if (user) showProfile(user);
    var reset = EP.accountConfig.passwordReset;
    if (reset?.verified) showNewPassword(reset);
    else if (reset) showVerification({ verification: reset });
    else if (EP.accountConfig.verification) showVerification({ verification: EP.accountConfig.verification });
    if (EP.ui) EP.ui.hydrateIcons(root);
    if (EP.animations) EP.animations.reveal(root);
  }

  EP.pages = EP.pages || {};
  EP.pages.account = { init: init };
})(window);
