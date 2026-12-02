/* Identity and session data come from the account service. */
(function (global) {
  'use strict';

  var EP = global.EP;
  var config = EP.accountConfig;
  var current = config.user;
  var pending = false;

  async function submit(action, fields, photo) {
    if (pending) return { ok: false, error: 'An account request is already in progress.' };
    pending = true;
    try {
      var body = photo ? new global.FormData() : new URLSearchParams(fields);
      if (photo) body.append('photo', photo);
      if (action === 'logout' && EP.assistantConfig?.enabled) {
        // An assistant request has already rotated its token while waiting for the AI.
        var token = await global.fetch(EP.assistantConfig.tokenUrl, { cache: 'no-store' });
        if (!token.ok) return { ok: false, error: 'Could not connect. Please try again.' };
        var session = await token.json();
        if (session.userId !== current?.id) return { ok: false, error: 'Your session has changed. Refresh this page.' };
        config.csrf = session.csrf;
      }
      body.set(config.csrfName, config.csrf);
      var response = await global.fetch(config.base + action, {
        method: 'POST', credentials: 'same-origin', body: body,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      });
      if (response.status === 403) {
        return { ok: false, error: 'Refresh this page and try again.' };
      }
      var result = await response.json();
      if (result.csrf) config.csrf = result.csrf;
      if (!response.ok || !result.ok) {
        result.ok = false;
        result.error = result.error || 'The request could not be completed.';
      }
      if (result.ok && Object.prototype.hasOwnProperty.call(result, 'user')) current = result.user;
      return result;
    } catch (error) {
      return { ok: false, error: 'Could not reach EventsHub. Refresh the page and try again.' };
    } finally {
      pending = false;
    }
  }

  EP.account = {
    getCurrentUserSync: function () { return current; },
    getCurrentUser: function () { return Promise.resolve(current); },
    signUp: function (input) { return submit('signup', input); },
    login: function (input) { return submit('login', input); },
    updateProfile: function (input) { return submit('profile', input); },
    uploadPhoto: function (photo) { return submit('photo', null, photo); },
    removePhoto: function () { return submit('photo/remove'); },
    verifyEmail: function (id, code) { return submit('verify-email', { id: id, code: code }); },
    resendCode: function (id) { return submit('resend-code', { id: id }); },
    cancelVerification: function (id) { return submit('cancel-verification', { id: id }); },
    changePassword: function (input) { return submit('password', input); },
    passwordReset: function (step, input) { return submit('password-reset/' + step, input); },
    signOut: function () { return submit('logout'); }
  };
})(window);
