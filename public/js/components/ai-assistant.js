/* ==========================================================================
   EventsHub assistant — event planning and site help.
   ========================================================================== */

(function (global) {
  'use strict';

  var EP = global.EP = global.EP || {};
  var ui = EP.ui;
  var store = EP.store;
  var MD = EP.options;
  var adminTopics = [
    { id: 'reviews', icon: 'clipboard-check', question: 'Which events are waiting for review?' },
    { id: 'calendar', icon: 'calendar-days', question: 'Are there venue conflicts next week?' },
    { id: 'analytics', icon: 'chart-no-axes-column', question: 'Pila ang mga check-in niaging semana?' },
    { id: 'history', icon: 'archive-x', question: 'Which events have been removed?' }
  ];

  function deadlineLabel(date) {
    return date ? 'Due ' + ui.formatShortDate(date) : 'No deadline recorded';
  }

  function responseFor(kind, event) {
    var reqs = store.getRequirementsForEvent(event.id);
    var tasks = store.getTasksForEvent(event.id);
    var incomplete = reqs.filter(function (r) { return !r.done; }).sort(function (a, b) {
      return (a.deadline || '9999-99-99').localeCompare(b.deadline || '9999-99-99');
    });
    var upcomingTasks = tasks.filter(function (t) { return t.status !== 'Completed'; }).sort(function (a, b) {
      return (a.dueDate || '9999-99-99').localeCompare(b.dueDate || '9999-99-99') || a.title.localeCompare(b.title);
    });

    if (!reqs.length && kind !== 'delegation') return 'No requirements are recorded for this event.';
    if (kind === 'requirements') {
      return incomplete.length
        ? 'Consider these remaining requirements: <ul>' + incomplete.slice(0, 5).map(function (r) {
            return '<li>' + ui.escapeHtml(r.name) + ' — ' + ui.escapeHtml(deadlineLabel(r.deadline)) + '</li>';
          }).join('') + '</ul>'
        : 'All recorded requirements for this event are marked complete.';
    }
    if (kind === 'delegation') {
      return upcomingTasks.length
        ? 'Open tasks by nearest deadline: <ul>' + upcomingTasks.slice(0, 5).map(function (t) {
            var names = store.getTaskAssigneeIds(t).map(function (id) { var m = store.getMember(id); return m ? m.name : ''; }).filter(Boolean);
            return '<li>' + ui.escapeHtml(t.title) + ' — ' + ui.escapeHtml(names.length ? names.join(', ') : 'unassigned') +
              ' · ' + ui.escapeHtml(deadlineLabel(t.dueDate)) + '</li>';
          }).join('') + '</ul>'
        : (tasks.length ? 'No open tasks remain for this event.' : 'No tasks are recorded for this event.');
    }
    if (kind === 'schedule') {
      return incomplete.length
        ? 'Remaining requirements by deadline: <ul>' + incomplete.slice(0, 5).map(function (r) {
            return '<li>' + ui.escapeHtml(deadlineLabel(r.deadline)) + ' — ' + ui.escapeHtml(r.name) + '</li>';
          }).join('') + '</ul>'
        : 'No unfinished requirements are recorded for this event.';
    }
    return incomplete.length
      ? incomplete.length + ' requirement' + (incomplete.length === 1 ? ' is' : 's are') + ' still incomplete for ' + ui.escapeHtml(event.title) + '.'
      : 'No gaps found in the recorded requirements for this event.';
  }

  function topicButtons(topics) {
    return topics.map(function (topic) {
      return '<button type="button" class="ai-suggestion" data-ai-suggest="' + ui.escapeHtml(topic.id) + '">' +
        ui.icon(topic.icon) + ' ' + ui.escapeHtml(topic.question || topic.label) + '</button>';
    }).join('');
  }

  function render(event, topics) {
    var config = EP.assistantConfig;
    var starters = event ? topics.slice(0, 3) : ['workshop', 'assign', 'open-registration'].map(function (id) {
      return topics.find(function (topic) { return topic.id === id; });
    }).filter(Boolean);
    if (!starters.length) starters = topics.slice(0, 3);
    var privacy = 'Your question and recent chat' + (config.admin ? ', along with relevant admin records,'
      : event ? ', along with selected event records,' : '') + ' are sent to the AI provider.';
    var unavailable = config.admin ? 'The Campus Admin assistant is not configured.' : EP.account.getCurrentUserSync()
      ? 'AI questions are not set up yet. You can still use Quick answers.'
      : '<a href="' + ui.escapeHtml(EP.urls.account) + '">Sign in to send a message</a>. Quick answers are available now.';
    var quickButton = '<button type="button" class="ai-quick-toggle" data-action="ai-quick" aria-expanded="false" aria-controls="aiQuickAnswers">' +
      ui.icon('zap') + (config.admin ? ' Suggested questions' : ' Quick answers') + '</button>';
    var quickAnswers = '<div id="aiQuickAnswers" class="ai-suggestions ai-quick-answers" hidden>' + topicButtons(topics) + '</div>';
    var micButton = config.admin ? '<button type="button" class="ai-mic" data-action="ai-mic" aria-pressed="false" aria-describedby="aiVoiceStatus">' +
      ui.icon('mic') + '<span class="sr-only">Dictate in English</span></button>' : '';
    var formDetails = config.admin
      ? '<p id="aiVoiceStatus" class="ai-panel__hint ai-voice-status" role="status"></p>' +
        '<div class="ai-form__options">' +
          '<details class="ai-form__option ai-form__privacy"><summary>Privacy details</summary>' +
            '<p>' + ui.escapeHtml(privacy) + ' When you dictate, your browser may use an online speech service.</p></details>' +
        '</div><p class="ai-panel__hint" id="aiPrivacy">Leave out personal information.</p>'
      : '<p class="ai-panel__hint" id="aiPrivacy" title="' + ui.escapeHtml(privacy) + '">' +
        ui.escapeHtml(privacy) + ' Leave out personal information.</p>';
    return '' +
      '<div class="ai-dock" id="aiDock">' +
        '<dialog class="ai-panel' + (config.admin ? ' ai-panel--admin' : '') + '" id="aiPanel" aria-labelledby="aiTitle">' +
          '<header class="ai-panel__head"><div class="ai-panel__identity">' +
            '<span class="ai-panel__mark" aria-hidden="true">' + ui.icon('sparkles') + '</span>' +
            '<div><h2 id="aiTitle" class="ai-panel__title">EventsHub Assistant</h2>' +
             '<p class="ai-panel__context">' + ui.escapeHtml(config.admin ? 'Campus Admin' : event ? event.title : 'Campus event help') + '</p></div></div>' +
            '<button type="button" class="btn btn--ghost btn--sm btn--icon" data-action="ai-close" aria-label="Close assistant" autofocus>' + ui.icon('x') + '</button></header>' +
          '<div class="ai-chat" tabindex="0" role="region" aria-label="Chat transcript">' +
            '<div class="ai-transcript">' +
            '<div class="ai-welcome"><h3>How can I help?</h3>' +
               '<p>' + (config.admin ? 'Ask about Campus Admin records in English or Cebuano.' :
                 event ? 'Ask about this event’s tasks, deadlines, or what to plan next.' : 'Ask about EventsHub or get help planning a campus event.') + '</p>' +
               (config.admin ? '' : '<div class="ai-suggestions">' + topicButtons(starters) + '</div>') + '</div>' +
            (config.admin ? '<div class="ai-chat__suggestions">' + quickButton + quickAnswers + '</div>' : '') +
            '<div id="aiResponse" class="ai-messages" role="log" aria-label="Conversation"></div>' +
            '<div class="ai-status ai-message ai-message--assistant" role="status" hidden></div>' +
            (config.admin ? '' : quickAnswers) + '</div>' +
          '</div>' +
          '<footer class="ai-panel__foot">' +
            (config.admin ? '' : '<div class="ai-actions">' + quickButton + planButton() + '</div>') +
            (config.enabled
              ? '<form class="ai-form" method="post"><div class="ai-form__row">' +
                  '<label class="sr-only" for="aiQuestion">Message EventsHub</label>' +
                  '<textarea id="aiQuestion" name="question" rows="2" maxlength="' + config.maxQuestionLength +
                     '" required aria-describedby="aiPrivacy" placeholder="Message EventsHub…"></textarea>' +
                   micButton +
                   '<button class="btn btn--primary ai-send" type="submit" aria-label="Send message">' +
                    '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5m-6 6 6-6 6 6"/></svg></button>' +
                 '</div>' + formDetails + '</form>'
              : '<p class="ai-panel__hint">' + unavailable + '</p>') +
          '</footer>' +
        '</dialog>' +
        '<button type="button" class="ai-button" data-action="ai-toggle" aria-expanded="false" aria-controls="aiPanel">' +
          ui.icon('sparkles') + '<span>AI Assistant</span>' +
        '</button>' +
      '</div>';
  }

  function planButton(idea) {
    if (!EP.account.getCurrentUserSync()) return '';
    return '<a class="ai-quick-toggle" data-action="ai-plan" data-idea="' + ui.escapeHtml(idea || '') +
      '" href="' + ui.escapeHtml(EP.urls.events + '?plan=1') + '">' + ui.icon('calendar-plus') + ' Plan an event</a>';
  }

  function answerHtml(answer, event, question) {
    var eventUrl = event ? EP.urls.events + '/' + encodeURIComponent(event.id) : null;
    var facts = event ? answer.facts.map(function (fact) {
      return '<li>' + ui.escapeHtml(fact.text) + '</li>';
    }).join('') : '';
    var action = '';
    if (answer.action === 'browse') {
      action = chatLink(EP.urls.home + '#upcoming-events', 'View upcoming events');
    } else if (answer.action === 'plan-event') {
      action = planButton(question);
    } else if (facts) {
      var tasks = answer.facts[0].section === 'tasks';
      action = chatLink(eventUrl + (tasks ? '/tasks' : '/details'), tasks ? 'View tasks' : 'View event details');
    }
    var suggestions = answer.suggestions.map(function (suggestion) {
      return '<li>' + ui.escapeHtml(suggestion) + '</li>';
    }).join('');
    var body = '<p class="ai-answer">' + ui.escapeHtml(answer.answer) + '</p>' +
      (suggestions ? '<ul>' + suggestions + '</ul>' : '') +
      (facts ? '<details><summary>Supporting records</summary><ul>' + facts + '</ul></details>' : '');
    return body + (answer.recordsOmitted ? '<p class="ai-message__note">Some event records were omitted. Unfinished items with deadlines were prioritized.</p>' : '') + action;
  }

  function chatLink(url, label) {
    return '<a class="ai-message__link" href="' + ui.escapeHtml(url) + '">' + ui.escapeHtml(label) + ' <span aria-hidden="true">→</span></a>';
  }

  async function currentToken(userId) {
    var token = await global.fetch(EP.assistantConfig.tokenUrl, { cache: 'no-store' });
    if (!token.ok) throw new Error('Could not reach EventsHub. Try again or use Quick answers.');
    var session = await token.json();
    if (!userId || session.userId !== userId) throw new Error('Your session has changed. Sign in again to ask a question.');
    return session.csrf;
  }

  async function askAboutSite(text, userId, history) {
    var csrf = await currentToken(userId);
    var response = await global.fetch(EP.assistantConfig.url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({
        question: text, history: history, analytics: EP.assistantConfig.analytics, [EP.accountConfig.csrfName]: csrf
      })
    });
    var answer = await response.json().catch(function () { return {}; });
    var valid = typeof answer.answer === 'string' && (EP.assistantConfig.admin ? Array.isArray(answer.sources)
      : Array.isArray(answer.facts) && Array.isArray(answer.suggestions));
    if (!response.ok || !valid) {
      throw new Error(answer.error || 'Could not ask the assistant. Try again or use Quick answers.');
    }
    return answer;
  }

  function quickAnswer(topic, event) {
    if (event) return responseFor(topic.id, event);
    var url = EP.urls[topic.route];
    return '<p>' + ui.escapeHtml(topic.answer) + '</p>' +
      (topic.id === 'browse' ? chatLink(EP.urls.home + '#upcoming-events', 'View upcoming events')
         : (url ? chatLink(url, 'Open Events') : ''));
  }

  function keyPoints(text) {
    var sentences = typeof Intl.Segmenter === 'function'
      ? Array.from(new Intl.Segmenter(undefined, { granularity: 'sentence' }).segment(text), function (part) { return part.segment; })
      : text.split(/([.!?。！？])(?:\s+|$)/).reduce(function (parts, piece, index) {
        if (index % 2) parts[parts.length - 1] += piece;
        else parts.push(piece);
        return parts;
      }, []);
    return sentences.map(function (sentence) { return sentence.trim(); }).filter(function (sentence) {
      return sentence && !/^(?:sure|of course|happy to help)[.!]$/i.test(sentence);
    }).slice(0, 2).join(' ');
  }

  function quickKeyPoints(message) {
    var items = Array.from(message.querySelectorAll('li')).slice(0, 2);
    if (items.length) {
      return items.map(function (item) { return item.textContent + '.'; }).join(' ');
    }
    return keyPoints(message.querySelector('p')?.textContent || message.lastChild.textContent);
  }

  function mount(root, event) {
    var admin = Boolean(EP.assistantConfig.admin);
    var topics = admin ? adminTopics : event ? MD.aiSuggestions : EP.assistantConfig.siteTopics;
    root.innerHTML = render(event, topics);
    var panel = root.querySelector('#aiPanel');
    var button = root.querySelector('[data-action="ai-toggle"]');
    var form = panel.querySelector('.ai-form');
    var question = panel.querySelector('#aiQuestion');
    var submit = form?.querySelector('[type="submit"]');
    var chat = panel.querySelector('.ai-chat');
    var messages = panel.querySelector('#aiResponse');
    var welcome = panel.querySelector('.ai-welcome');
    var status = panel.querySelector('.ai-status');
    var quick = panel.querySelector('#aiQuickAnswers');
    var quickToggle = panel.querySelector('[data-action="ai-quick"]');
    var mobile = global.matchMedia('(max-width: 760px)');
    var history = [];
    var siteQuestionRequested = false;
    var refreshingForms = new WeakSet();
    var refreshedForms = new WeakSet();
    var speech = global.speechSynthesis;
    var canSpeak = typeof speech?.speak === 'function' && typeof global.SpeechSynthesisUtterance === 'function';
    var spokenReplies = new WeakMap();
    var playback = null;
    var mic = panel.querySelector('[data-action="ai-mic"]');
    var voiceStatus = panel.querySelector('#aiVoiceStatus');
    var Recognition = global.SpeechRecognition || global.webkitSpeechRecognition;
    var canDictate = typeof Recognition === 'function' && global.isSecureContext;
    var recognition = null;
    if (mic) {
      mic.disabled = !canDictate;
      if (mic.disabled) voiceStatus.textContent = 'Dictation is unavailable here. You can still type.';
    }
    if (admin && canSpeak) speech.getVoices?.();

    function finishDictation() {
      recognition = null;
      mic.setAttribute('aria-pressed', 'false');
      mic.querySelector('span').textContent = 'Dictate in English';
    }

    function cancelDictation() {
      if (!recognition) return;
      var active = recognition;
      finishDictation();
      active.abort();
      voiceStatus.textContent = 'Dictation stopped. You can still edit and send your question.';
    }

    function dictate() {
      if (recognition) {
        recognition.stop();
        return;
      }
      stopPlayback();
      var active = new Recognition();
      recognition = active;
      active.lang = 'en-PH';
      active.interimResults = false;
      var heard = false;
      active.onresult = function (event) {
        if (recognition !== active) return;
        var transcript = Array.from(event.results).map(function (result) { return result[0].transcript; }).join(' ').trim();
        if (!transcript) return;
        heard = true;
        question.value = [question.value.trim(), transcript].filter(Boolean).join(' ').slice(0, question.maxLength);
        voiceStatus.textContent = 'Transcript ready. Edit it before sending.';
        question.focus();
      };
      active.onerror = function (event) {
        if (recognition !== active) return;
        finishDictation();
        voiceStatus.textContent = event.error === 'language-not-supported' ? 'English dictation is unavailable in this browser. You can still type.'
          : event.error === 'not-allowed' ? 'Microphone access was denied. You can type your question.'
          : 'Could not transcribe speech. Try again or type your question.';
      };
      active.onend = function () {
        if (recognition !== active) return;
        finishDictation();
        if (!heard) voiceStatus.textContent = 'No transcript was captured. Try again or type your question.';
      };
      try {
        active.start();
        mic.setAttribute('aria-pressed', 'true');
        mic.querySelector('span').textContent = 'Stop dictation';
        voiceStatus.textContent = 'Listening…';
      } catch (error) {
        finishDictation();
        voiceStatus.textContent = 'Could not start dictation. You can type your question.';
      }
    }

    function voiceFor(language) {
      if (language !== 'en-PH') return null;
      var voices = speech.getVoices?.() ?? [];
      return voices.find(function (voice) { return voice.lang.toLowerCase() === 'en-ph'; })
        || voices.find(function (voice) { return voice.lang.toLowerCase().split('-')[0] === 'en'; });
    }

    if (form && !event) {
      global.addEventListener('ep:assistant-request', function () { siteQuestionRequested = true; });
      document.addEventListener('submit', async function (submission) {
        var otherForm = submission.target;
        if (!siteQuestionRequested || submission.defaultPrevented || refreshedForms.has(otherForm)) return;
        var field = otherForm.elements.namedItem(EP.accountConfig.csrfName);
        if (!field) return;
        // A site question rotates the token while existing page forms are still open.
        submission.preventDefault();
        if (refreshingForms.has(otherForm)) return;
        refreshingForms.add(otherForm);
        try {
          field.value = await currentToken(EP.account.getCurrentUserSync()?.id);
          refreshedForms.add(otherForm);
          otherForm.requestSubmit(submission.submitter || undefined);
        } catch (error) {
          ui.toast(error.message, 'warning');
        } finally {
          refreshingForms.delete(otherForm);
          refreshedForms.delete(otherForm);
        }
      });
    }

    function open() {
      if (mobile.matches) panel.showModal();
      else panel.show();
      button.setAttribute('aria-expanded', 'true');
      updateViewport();
      if (!mobile.matches && question) question.focus();
    }

    function finishPlayback() {
      playback.button.querySelector('span').textContent = admin ? 'Read aloud' : 'Listen to key points';
      playback = null;
    }

    function stopPlayback() {
      if (!playback) return;
      finishPlayback();
      speech.cancel();
    }

    function listen(control) {
      var wasPlaying = playback?.button === control;
      stopPlayback();
      if (wasPlaying) return;

      cancelDictation();
      var reply = spokenReplies.get(control);
      var text = admin ? reply.text : reply.text.replace(/₱\s*(\d+(?:,\d{3})*(?:\.\d+)?)/g, '$1 Philippine pesos');
      var utterance = new global.SpeechSynthesisUtterance(text);
      if (reply.voice) {
        utterance.voice = reply.voice;
        utterance.lang = reply.voice.lang;
      }
      playback = { button: control, utterance: utterance };
      control.querySelector('span').textContent = 'Stop';
      function complete(error) {
        if (playback?.utterance !== utterance) return;
        finishPlayback();
        if (error) ui.toast('Audio playback is unavailable. You can still read the reply.', 'warning');
      }
      utterance.onend = function () { complete(false); };
      utterance.onerror = function () { complete(true); };
      try {
        speech.speak(utterance);
      } catch (error) {
        complete(true);
      }
    }

    function close() {
      cancelDictation();
      stopPlayback();
      panel.close();
    }

    function updateViewport() {
      var viewport = global.visualViewport;
      if (!panel.open || !mobile.matches || !viewport) return;
      panel.style.setProperty('--ai-viewport-height', viewport.height + 'px');
      panel.style.setProperty('--ai-viewport-top', viewport.offsetTop + 'px');
    }

    function showQuick(show) {
      quick.hidden = !show;
      quickToggle.setAttribute('aria-expanded', String(show));
      if (show) quick.querySelector('button')?.focus();
    }

    function appendMessage(speaker, html, spokenText, language) {
      var message = document.createElement('div');
      message.className = 'ai-message ai-message--' + speaker;
      message.innerHTML = '<span class="sr-only">' + (speaker === 'user' ? 'You: ' : 'Assistant: ') + '</span>' + html;
      if (canSpeak && spokenText) {
        var summary = admin ? spokenText : typeof spokenText === 'function' ? spokenText(message) : keyPoints(spokenText);
        var voice = admin ? voiceFor(language) : null;
        if (summary && (!admin || voice)) {
          var control = document.createElement('button');
          control.type = 'button';
          control.className = 'ai-quick-toggle ai-listen';
          control.innerHTML = ui.icon('volume-2') + (admin ? '<span>Read aloud</span>' : '<span>Listen to key points</span>');
          spokenReplies.set(control, { text: summary, voice: voice });
          message.appendChild(control);
        }
      }
      messages.appendChild(message);
      if (speaker === 'assistant') ui.hydrateIcons(message);
      chat.scrollTop = chat.scrollHeight;
    }

    function startMessage(text) {
      welcome.hidden = true;
      showQuick(false);
      appendMessage('user', '<p class="ai-answer">' + ui.escapeHtml(text) + '</p>');
    }

    function remember(text, reply) {
      history.push({ question: text, reply: Array.from(reply).slice(0, EP.assistantConfig.historyReplyLength).join('') });
      if (history.length > EP.assistantConfig.historyTurns) history.shift();
    }

    function setPending(pending) {
      submit.disabled = pending;
      quickToggle.disabled = pending;
      status.hidden = !pending;
    }

    mobile.addEventListener('change', function () {
      if (!panel.open) return;
      close();
      open();
    });
    global.visualViewport?.addEventListener('resize', updateViewport);
    global.visualViewport?.addEventListener('scroll', updateViewport);
    panel.addEventListener('close', function () {
      if (panel.open) return;
      cancelDictation();
      stopPlayback();
      button.setAttribute('aria-expanded', 'false');
      showQuick(false);
      if (!EP.wizard?.isOpen()) button.focus({ preventScroll: true });
    });
    global.addEventListener('pagehide', function () {
      cancelDictation();
      stopPlayback();
      history = [];
      messages.replaceChildren();
      welcome.hidden = false;
      if (form) {
        question.value = '';
        setPending(false);
      }
      if (panel.open) close();
    });

    if (form) {
      question.addEventListener('keydown', function (e) {
        if (mobile.matches || e.key !== 'Enter' || e.shiftKey || e.isComposing || e.keyCode === 229) return;
        e.preventDefault();
        form.requestSubmit();
      });
      form.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (submit.disabled || recognition) return;
        var text = question.value.trim();
        if (!text) { question.focus(); return; }

        var userId = EP.account.getCurrentUserSync()?.id;
        var currentChat = history;
        startMessage(text);
        question.value = '';
        if (mic && canDictate) voiceStatus.textContent = '';
        question.focus({ preventScroll: true });
        status.innerHTML = '<span class="ai-typing" aria-hidden="true"><i></i><i></i><i></i></span><span class="sr-only">Assistant is typing</span>';
        setPending(true);
        if (mic && !mic.disabled) mic.disabled = true;
        chat.scrollTop = chat.scrollHeight;
        if (!event) siteQuestionRequested = true;
        try {
          var result = event ? await store.askAboutEvent(event.id, text, history) : await askAboutSite(text, userId, history);
          if (history !== currentChat || EP.account.getCurrentUserSync()?.id !== userId) return;
          status.hidden = true;
          var reply = result.answer;
          if (admin) {
            var range = result.attendanceRange;
            var dates = range ? (result.language === 'ceb-PH' ? 'Petsa sa attendance: ' : 'Attendance dates: ') +
              range.from + ' – ' + range.through : '';
            var links = result.sources.map(function (source) { return chatLink(source.url, source.label); }).join(' ');
            appendMessage('assistant', '<p class="ai-answer" lang="' + ui.escapeHtml(result.language) + '">' + ui.escapeHtml(reply) +
              '</p>' + (dates ? '<p class="ai-message__note">' + ui.escapeHtml(dates) + '</p>' : '') + links,
              [reply, dates].filter(Boolean).join(' '), result.language);
            if (dates) reply += '\n' + dates;
          } else {
            appendMessage('assistant', answerHtml(result, event, text), reply);
            reply = [reply].concat(result.suggestions, result.facts.map(function (fact) { return fact.text; })).join('\n');
          }
          remember(text, reply);
        } catch (error) {
          if (history === currentChat && EP.account.getCurrentUserSync()?.id === userId) {
            status.hidden = true;
            appendMessage('assistant', '<p>' + ui.escapeHtml(error instanceof TypeError
              ? (admin ? 'Could not reach EventsHub. Please try again.' : 'Could not reach EventsHub. Try again or use Quick answers.')
              : error.message) + '</p>');
            if (!question.value) question.value = text;
          }
        } finally {
          if (history === currentChat) setPending(false);
          if (mic && canDictate) mic.disabled = false;
        }
      });
    }

    root.addEventListener('click', function (e) {
      if (e.target.closest('[data-action="ai-mic"]')) { if (!mic.disabled) dictate(); return; }
      var control = e.target.closest('.ai-listen');
      if (control && panel.open && spokenReplies.has(control)) { listen(control); return; }
      if (e.target.closest('[data-action="ai-toggle"]')) {
        if (panel.open) close(); else open();
        return;
      }
      if (e.target.closest('[data-action="ai-close"]')) { close(); return; }
      var planTrigger = e.target.closest('[data-action="ai-plan"]');
      if (planTrigger && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey) {
        var brief = planTrigger.dataset.idea;
        if (EP.wizard) {
          e.preventDefault();
          if (EP.wizard.isOpen()) {
            ui.toast('Finish or close the open event wizard first.', 'warning');
            return;
          }
          close();
          EP.wizard.open(brief, button);
        } else {
          try {
            global.sessionStorage.setItem('ep.event-brief', JSON.stringify({ user: EP.account.getCurrentUserSync()?.id, brief: brief }));
          } catch (error) { /* The link still opens the planner. */ }
        }
        return;
      }
      if (e.target.closest('[data-action="ai-quick"]')) { showQuick(quick.hidden); return; }
      if (e.target.closest('.ai-message__link') && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey) {
        close();
        return;
      }
      var suggestion = e.target.closest('[data-ai-suggest]');
      if (suggestion && !submit?.disabled) {
        var topic = topics.find(function (item) { return item.id === suggestion.dataset.aiSuggest; });
        var text = topic.question || topic.label;
        if (admin) {
          if (question) {
            question.value = text;
            showQuick(false);
            question.focus();
          }
          return;
        }
        startMessage(text);
        appendMessage('assistant', quickAnswer(topic, event), quickKeyPoints);
        // Event quick answers can include assignee names; keep those local.
        if (!event && form) remember(text, topic.answer);
        quickToggle.focus({ preventScroll: true });
      }
    });
    panel.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape' || e.isComposing) return;
      e.preventDefault();
      if (quick.hidden) close();
      else { showQuick(false); quickToggle.focus(); }
    });
    if (EP.wizard && EP.account.getCurrentUserSync() && new URLSearchParams(global.location.search).get('plan') === '1') {
      var initial = '';
      try {
        var handoff = global.sessionStorage.getItem('ep.event-brief');
        global.sessionStorage.removeItem('ep.event-brief');
        var detail = JSON.parse(handoff);
        if (detail?.user === EP.account.getCurrentUserSync().id && typeof detail.brief === 'string') initial = detail.brief;
      } catch (error) { /* The planner can start with an empty brief. */ }
      var location = new URL(global.location.href);
      location.searchParams.delete('plan');
      global.history.replaceState(global.history.state, '', location);
      EP.wizard.open(initial);
    }
  }

  EP.components = EP.components || {};
  EP.components.ai = { mount: mount };
})(window);
