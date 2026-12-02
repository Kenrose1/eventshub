/* ==========================================================================
   Tasks tab — organizer-managed responsibilities for one event.
   ========================================================================== */

(function (global) {
  'use strict';

  var EP = global.EP = global.EP || {};
  var ui = EP.ui;
  var store = EP.store;
  var filters = { query: '', status: 'all' };
  var formOpen = false;
  var editingId = null;
  var selectedTaskId = null;
  var suggestedTask = null;
  var planReview = null;
  var planSlot = null;

  function reset() {
    filters = { query: '', status: 'all' };
    formOpen = false;
    editingId = null;
    selectedTaskId = null;
    suggestedTask = null;
    planReview = null;
    planSlot = null;
  }

  function memberName(id) {
    var m = store.getMember(id);
    return m ? m.name : 'Unassigned';
  }

  function currentUser() {
    return EP.account && EP.account.getCurrentUserSync ? EP.account.getCurrentUserSync() : null;
  }

  function canManageStatus(event) {
    var user = currentUser();
    return !!(!event.archived && user && store.isEventOrganizer(event.id, user.id));
  }

  function sortByDeadline(tasks) {
    return tasks.slice().sort(function (a, b) {
      var aCompleted = a.status === 'Completed';
      var bCompleted = b.status === 'Completed';
      if (aCompleted !== bCompleted) return aCompleted ? 1 : -1;
      var aDate = String(a.dueDate || '');
      var bDate = String(b.dueDate || '');
      if (!aDate && bDate) return 1;
      if (aDate && !bDate) return -1;
      return aDate.localeCompare(bDate) || String(a.title || '').localeCompare(String(b.title || ''));
    });
  }

  function sortTimelineByDeadline(tasks) {
    return tasks.slice().sort(function (a, b) {
      var aDate = String(a.dueDate || '');
      var bDate = String(b.dueDate || '');
      if (!aDate && bDate) return 1;
      if (aDate && !bDate) return -1;
      return aDate.localeCompare(bDate) || String(a.title || '').localeCompare(String(b.title || ''));
    });
  }

  function budgetSummaryHtml(event) {
    var summary = store.getBudgetSummary(event.id);
    var width = Math.max(0, Math.min(100, summary.percent));
    return '' +
      '<section class="card task-budget-card" aria-labelledby="taskBudgetTitle">' +
        '<div class="task-budget-card__heading"><h2 id="taskBudgetTitle">Live budget allocation</h2><span class="badge' + (summary.overBudget ? ' badge--warning' : ' badge--success') + '">' + summary.percent + '%</span></div>' +
        '<div class="task-budget-summary">' +
          '<div><span>Total budget</span><strong class="tabular-nums">' + ui.escapeHtml(store.formatCurrency(summary.totalBudgetCents)) + '</strong></div>' +
          '<div><span>Allocated</span><strong class="tabular-nums">' + ui.escapeHtml(store.formatCurrency(summary.allocatedCents)) + '</strong></div>' +
          '<div><span>Remaining</span><strong class="tabular-nums' + (summary.overBudget ? ' is-over' : '') + '">' + ui.escapeHtml(store.formatCurrency(summary.remainingCents)) + '</strong></div>' +
        '</div>' +
        '<div class="progress-track" aria-label="' + summary.percent + ' percent of event budget allocated"><div class="progress-fill' + (summary.overBudget ? ' is-over' : '') + '" style="width:' + width + '%"></div></div>' +
        (summary.overBudget ? '<p class="task-budget-card__warning" role="status">Task allocations exceed the event budget by ' + ui.escapeHtml(store.formatCurrency(-summary.remainingCents)) + '.</p>' : '') +
      '</section>';
  }

  function memberNames(task) {
    var ids = store.getTaskAssigneeIds(task);
    return ids.length ? ids.map(memberName).join(', ') : 'Unassigned';
  }

  function taskDeadline(task) {
    return task.dueDate ? ui.formatShortDate(task.dueDate) : 'No deadline';
  }

  function filtered(event) {
    var q = filters.query.trim().toLowerCase();
    return sortByDeadline(store.getTasksForEvent(event.id)).filter(function (t) {
      if (filters.status !== 'all' && t.status !== filters.status) return false;
      if (!q) return true;
      return [t.title, t.description, memberNames(t), t.dueDate]
        .some(function (v) { return String(v || '').toLowerCase().indexOf(q) >= 0; });
    });
  }

  function timelineDetailsHtml(task) {
    if (!task) {
      return '<div class="task-timeline-details task-timeline-details--empty"><span class="section-mini-title">Task details</span><p>Select a task to inspect its deadline and assignment.</p></div>';
    }
    var done = task.status === 'Completed';
    return '' +
      '<div class="task-timeline-details" id="taskTimelineDetails" aria-live="polite">' +
        '<div class="task-timeline-details__heading"><span class="section-mini-title">Selected task</span><h3>' + ui.escapeHtml(task.title) + '</h3><p>' + ui.escapeHtml(task.description || 'No description provided.') + '</p></div>' +
        '<dl class="task-timeline-details__grid">' +
          '<div><dt>Deadline</dt><dd>' + ui.escapeHtml(taskDeadline(task)) + '</dd></div>' +
          '<div><dt>Assigned to</dt><dd>' + ui.escapeHtml(memberNames(task)) + '</dd></div>' +
          '<div><dt>Status</dt><dd><span class="badge' + (done ? ' badge--success' : '') + '">' + ui.escapeHtml(task.status || 'Todo') + '</span></dd></div>' +
          '<div><dt>Budget</dt><dd>' + ui.escapeHtml(store.formatCurrency(task.budgetCents)) + '</dd></div>' +
        '</dl>' +
      '</div>';
  }

  function timelineHtml(event, visibleTasks) {
    var tasks = sortTimelineByDeadline(visibleTasks || []);
    if (!tasks.some(function (task) { return task.id === selectedTaskId; })) selectedTaskId = tasks.length ? tasks[0].id : null;
    var selectedTask = tasks.find(function (task) { return task.id === selectedTaskId; }) || null;
    var items = tasks.map(function (task, index) {
      var selected = task.id === selectedTaskId;
      var done = task.status === 'Completed';
      var deadline = taskDeadline(task);
      return '' +
        '<div class="timeline-item task-deadline-timeline__item' + (selected ? ' is-selected' : '') + (done ? ' is-completed' : '') + '" data-task-timeline-item="' + ui.escapeHtml(task.id) + '">' +
          '<div class="timeline-item__top">' +
            '<button type="button" class="timeline-dot" data-task-milestone="' + ui.escapeHtml(task.id) + '" aria-label="Select task ' + (index + 1) + ': ' + ui.escapeHtml(task.title) + '" aria-pressed="' + selected + '"></button>' +
            '<span class="timeline-item__date">' + ui.escapeHtml(deadline) + '</span>' +
          '</div>' +
          '<button type="button" class="timeline-event task-deadline-timeline__task" data-task-milestone="' + ui.escapeHtml(task.id) + '" aria-pressed="' + selected + '">' +
            '<span class="timeline-event__time">' + ui.escapeHtml(task.status || 'Todo') + '</span>' +
            '<span class="timeline-event__title">' + ui.escapeHtml(task.title) + '</span>' +
            '<span class="timeline-event__foot"><span>' + ui.icon('users') + ui.escapeHtml(memberNames(task)) + '</span><span>' + ui.escapeHtml(store.formatCurrency(task.budgetCents)) + '</span></span>' +
          '</button>' +
        '</div>';
    }).join('');
    return '' +
      '<section class="card task-deadline-timeline" aria-labelledby="taskTimelineHeading">' +
        '<div class="card__header"><div class="card__title-group"><span class="eyebrow">Deadlines</span><h2 class="section-heading" id="taskTimelineHeading">Task timeline</h2><p class="card__subtitle">Select a task to inspect its deadline and assignment.</p></div></div>' +
        (tasks.length ? '<div class="timeline-viewport" tabindex="0" aria-label="Task deadlines, scroll horizontally for more"><div class="timeline-track">' + items + '</div></div>' : '<div class="empty-state">' + ui.icon('calendar-x') + '<strong>No tasks match</strong><p>Try another search or status filter to see task deadlines.</p></div>') +
        timelineDetailsHtml(selectedTask) +
      '</section>';
  }

  function statsHtml(event) {
    var p = store.getProgress(event.id);
    return '' +
      '<div class="stat-strip">' +
        '<div class="card stat-card anim-item"><span class="stat-card__label">Total tasks</span><span class="stat-card__value tabular-nums">' + p.totalTasks + '</span></div>' +
        '<div class="card stat-card anim-item"><span class="stat-card__label">Todo</span><span class="stat-card__value tabular-nums">' + p.todoTasks + '</span></div>' +
        '<div class="card stat-card anim-item"><span class="stat-card__label">Completed</span><span class="stat-card__value tabular-nums">' + p.completedTasks + '</span></div>' +
      '</div>';
  }

  var QUALITY_LABELS = {
    unassigned: 'No assignee yet',
    no_deadline: 'No deadline set',
    late_deadline: 'Due after the event date',
    no_details: 'No description or instructions'
  };

  function planReviewHtml(review) {
    var busy = review.checking || review.saving;
    var result = review.result;
    var checks = result?.checks || null;
    var message = 'Compare listed requirements with existing tasks. You decide what to add.';
    if (review.checking) message = 'Checking listed requirements against this event’s tasks…';
    else if (review.error) message = review.error;
    else if (result?.assistantUnavailable) message = 'AI suggestions are unavailable right now, but the checks below are current.';
    else if (result?.noRequirementsToReview) message = 'No listed requirements are left to review.';
    else if (result?.suggestions.length) message = 'Review these possible gaps before adding anything.';
    else if (result) message = review.resolved ? 'You’ve reviewed all of these suggestions. You can check the plan again.' : 'No missing tasks were suggested for the listed requirements.';

    var sections = '';
    if (checks && checks.state === 'empty') {
      sections = '<p class="muted">Add requirements and tasks to this event, then check the plan.</p>';
    } else if (checks) {
      var stateInfo = {
        ready: ['Ready', 'badge--success'],
        needs_attention: ['Needs attention', 'badge--warning'],
        blocked: ['Blocked', 'badge--warning']
      }[checks.state] || ['Needs attention', 'badge--warning'];
      var issueCount = checks.blocking.length + checks.quality.length + (checks.budget ? 1 : 0);
      sections +=
        '<div class="task-plan-check__readiness">' +
          '<div class="task-plan-check__meter">' +
            '<div class="progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + checks.readiness + '" aria-label="Plan readiness">' +
              '<div class="progress-fill' + (checks.state === 'blocked' ? ' is-over' : '') + '" style="width:' + checks.readiness + '%"></div>' +
            '</div>' +
            '<span class="badge ' + stateInfo[1] + '">' + stateInfo[0] + '</span>' +
          '</div>' +
          '<p class="task-plan-check__counts">' + checks.taskCount + (checks.taskCount === 1 ? ' task' : ' tasks') + ' · ' +
            checks.requirementCount + (checks.requirementCount === 1 ? ' requirement' : ' requirements') + ' · ' +
            (issueCount ? issueCount + (issueCount === 1 ? ' issue found' : ' issues found') : 'no issues found') + '</p>' +
        '</div>';
      if (review.stale) {
        sections += '<p class="task-plan-check__stale" role="status">Plan changed since this check. Check again for updated results.</p>';
      }
      if (checks.blocking.length) {
        sections += '<h3 class="task-plan-check__section-title">Blocking issues</h3>' +
          '<p class="muted">Registration cannot open until these required tasks are complete.</p>' +
          '<ul class="task-plan-check__list">' + checks.blocking.map(function (item) {
            return '<li class="task-plan-check__issue is-blocking">' +
              '<div><strong>' + ui.escapeHtml(item.title) + '</strong><p>Marked Required before registration and still incomplete.</p></div>' +
              '<a class="btn btn--secondary btn--sm" href="#task-' + ui.escapeHtml(item.taskId) + '">View task</a></li>';
          }).join('') + '</ul>';
      }
      if (checks.quality.length) {
        sections += '<h3 class="task-plan-check__section-title">Task quality</h3>' +
          '<ul class="task-plan-check__list">' + checks.quality.map(function (item) {
            return '<li class="task-plan-check__issue">' +
              '<span class="task-plan-check__issue-label">' + (QUALITY_LABELS[item.kind] || 'Needs attention') + '</span>' +
              '<div><strong>' + ui.escapeHtml(item.title) + '</strong></div>' +
              '<button type="button" class="btn btn--secondary btn--sm" data-edit-task="' + ui.escapeHtml(item.taskId) + '">Edit task</button></li>';
          }).join('') + '</ul>';
      }
      if (checks.budget) {
        sections += '<h3 class="task-plan-check__section-title">Budget</h3>' +
          '<ul class="task-plan-check__list"><li class="task-plan-check__issue is-blocking">' +
          '<div><strong>Task allocations exceed the event budget by ' + ui.escapeHtml(store.formatCurrency(checks.budget.overByCents)) + '.</strong></div></li></ul>';
      }
    }

    var suggestions = result?.suggestions || [];
    var dismissedCount = suggestions.filter(function (item) { return review.dismissed[item.requirementId]; }).length;
    var visible = suggestions.filter(function (item) { return review.showDismissed || !review.dismissed[item.requirementId]; });
    if (visible.length) {
      var cards = visible.map(function (item) {
        var actionsDisabled = busy || formOpen ? ' disabled' : '';
        var dismissed = review.dismissed[item.requirementId];
        return '<li class="task-plan-check__item' + (dismissed ? ' is-dismissed' : '') + '">' +
          '<p class="section-mini-title">Requirement: ' + ui.escapeHtml(item.requirementName) + '</p>' +
          '<h3>' + ui.escapeHtml(item.title) + '</h3><p>' + ui.escapeHtml(item.reason) + '</p>' +
          (item.existingTaskId ? '<p>Does <strong>' + ui.escapeHtml(item.existingTaskTitle) + '</strong> already cover this work?</p>' : '') +
          '<div class="task-plan-check__actions">' +
            (item.existingTaskId ? '<button type="button" class="btn btn--secondary btn--sm" data-plan-covered="' + ui.escapeHtml(item.requirementId) + '"' + actionsDisabled + '>Already covered</button>' : '') +
            '<button type="button" class="btn btn--primary btn--sm" data-plan-add="' + ui.escapeHtml(item.requirementId) + '"' + actionsDisabled + '>Add task</button>' +
            '<button type="button" class="btn btn--ghost btn--sm" data-plan-' + (dismissed ? 'restore' : 'dismiss') + '="' + ui.escapeHtml(item.requirementId) + '"' + actionsDisabled + '>' + (dismissed ? 'Restore' : 'Dismiss') + '</button>' +
          '</div></li>';
      }).join('');
      sections += '<h3 class="task-plan-check__section-title">Suggested additions</h3>' +
        '<p class="muted">AI suggestions — verify them before acting. You decide what to add.</p>' +
        '<ul class="task-plan-check__list">' + cards + '</ul>';
    }
    if (dismissedCount) {
      sections += '<button type="button" class="task-plan-check__dismiss-toggle" data-plan-show-dismissed="' + !review.showDismissed + '">' +
        (review.showDismissed ? 'Hide dismissed suggestions' : 'Show dismissed (' + dismissedCount + ')') + '</button>';
    }

    return '<section class="card task-plan-check" aria-labelledby="taskPlanCheckHeading">' +
      '<div class="card__header"><h2 class="section-heading" id="taskPlanCheckHeading">Plan check</h2>' +
        '<button type="button" class="btn btn--secondary btn--sm" data-action="task-plan-check"' + (busy || formOpen ? ' disabled' : '') + '>' + ui.icon('sparkles') + ' ' + (result ? 'Check again' : 'Check my plan') + '</button></div>' +
      '<p class="meta-text" role="status" tabindex="-1">' + ui.escapeHtml(message) + '</p>' +
      sections +
      '</section>';
  }

  function paintPlanReview(focus) {
    if (!planSlot?.isConnected || planSlot.dataset.eventId !== planReview.eventId) return;
    planSlot.innerHTML = planReviewHtml(planReview);
    ui.hydrateIcons(planSlot);
    if (focus) planSlot.querySelector('[role="status"]').focus();
  }

  function resolveSuggestion(requirementId) {
    if (!planReview?.result) return;
    planReview.result.suggestions = planReview.result.suggestions.filter(function (item) {
      return item.requirementId !== requirementId;
    });
    planReview.resolved = true;
  }

  function formHtml(event) {
    if (!formOpen || !canManageStatus(event)) return '';
    var task = editingId ? store.getTask(editingId) : null;
    var fields = task || suggestedTask;
    return '' +
      '<form class="card anim-item task-form" id="taskForm" aria-labelledby="taskFormTitle">' +
        '<div class="card__header"><div class="card__title-group">' +
          '<span class="section-mini-title">' + (task ? 'Edit this responsibility' : 'New responsibility') + '</span>' +
          '<h2 class="section-heading" id="taskFormTitle">' + (task ? 'Edit task' : 'Add a task') + '</h2>' +
          '<p class="card__subtitle">Describe the work, assign it to your team, and set its deadline and budget.</p>' +
        '</div>' +
          '<button type="button" class="btn btn--ghost btn--sm" data-action="task-form-cancel">Cancel</button></div>' +
        '<div class="form-grid task-form__grid">' +
          '<div class="field field--full"><label for="taskTitle">Task title</label><input id="taskTitle" name="title" required value="' + ui.escapeHtml(fields?.title || '') + '" placeholder="e.g. Confirm venue booking"></div>' +
          '<div class="field field--full"><label for="taskDesc">Description</label><textarea id="taskDesc" name="description" placeholder="What needs to be done?">' + ui.escapeHtml(fields?.description || '') + '</textarea></div>' +
          '<div class="field field--full">' + EP.components.assigneePicker.markup('task-assignees') + '</div>' +
          '<div class="field"><label for="taskDue">Deadline</label><input type="date" id="taskDue" name="dueDate" value="' + ui.escapeHtml(task ? task.dueDate : suggestedTask ? '' : event.date) + '"></div>' +
          '<div class="field"><label for="taskBudget">Allocated budget (₱)</label><input type="number" min="0" step="0.01" id="taskBudget" name="budget" value="' + ui.escapeHtml(task ? ((Number(task.budgetCents) || 0) / 100).toFixed((Number(task.budgetCents) || 0) % 100 ? 2 : 0) : '0') + '" inputmode="decimal" placeholder="0"></div>' +
          '<div class="field field--full">' +
            '<label class="task-registration-option"><input type="checkbox" name="requiredForRegistration"' +
              (task?.requiredForRegistration ? ' checked' : '') + ' aria-describedby="taskRegistrationHint"> Required before registration</label>' +
            '<small id="taskRegistrationHint" class="muted">Complete this task before opening or reopening registration.</small>' +
          '</div>' +
        '</div>' +
        '<div class="task-form__actions"><button type="submit" class="btn btn--primary btn--sm">' + (task ? 'Save Changes' : 'Add Task') + '</button>' +
          '<button type="button" class="btn btn--secondary btn--sm" data-action="task-form-cancel">Cancel</button></div>' +
      '</form>';
  }

  function taskCard(task) {
    var done = task.status === 'Completed';
    var event = store.getEvent(task.eventId);
    var statusEditable = event && canManageStatus(event);
    var budget = store.formatCurrency(task.budgetCents);
    return '' +
      '<article class="card task-card' + (done ? ' is-done' : '') + '" id="task-' + ui.escapeHtml(task.id) + '" tabindex="-1" data-task-row="' + ui.escapeHtml(task.id) + '">' +
        '<button type="button" class="task-card__check' + (done ? ' is-done' : '') + '" data-toggle-task="' + ui.escapeHtml(task.id) + '" aria-pressed="' + done + '" aria-label="' + (statusEditable ? 'Change status of ' + ui.escapeHtml(task.title) : 'Only the event organizer can change task status') + '"' + (statusEditable ? '' : ' disabled title="Only the event organizer can change task status"') + '>' + (done ? ui.icon('check') : '') + '</button>' +
        '<div>' +
          '<h3 class="task-card__title">' + ui.escapeHtml(task.title) + '</h3>' +
          '<p class="task-card__desc">' + ui.escapeHtml(task.description || 'No description provided.') + '</p>' +
          '<div class="task-card__meta">' +
            '<span>' + ui.icon('user') + ui.escapeHtml(memberNames(task)) + '</span>' +
            '<span>' + ui.icon('calendar-days') + ui.escapeHtml(ui.formatShortDate(task.dueDate)) + '</span>' +
            '<span>' + ui.icon('wallet') + ui.escapeHtml(budget) + '</span>' +
            '<span class="badge' + (done ? ' badge--success' : '') + '">' + ui.escapeHtml(task.status || 'Todo') + '</span>' +
            (task.requiredForRegistration ? '<span class="badge">Required before registration</span>' : '') +
          '</div>' +
        '</div>' +
        (statusEditable ? '<div class="task-card__actions">' +
          '<button type="button" class="btn btn--ghost btn--sm btn--icon" data-edit-task="' + ui.escapeHtml(task.id) + '" aria-label="Edit task">' + ui.icon('pencil') + '</button>' +
          '<button type="button" class="btn btn--ghost btn--sm btn--icon" data-delete-task="' + ui.escapeHtml(task.id) + '" aria-label="Delete task">' + ui.icon('trash-2') + '</button>' +
        '</div>' : '') +
      '</article>';
  }

  function listHtml(event, visibleTasks) {
    var list = visibleTasks || filtered(event);
    if (!list.length) {
      return '<div class="empty-state">' + ui.icon('list-todo') + '<strong>No tasks match</strong><p>Try another filter or add a new task for this event.</p></div>';
    }
    return '<div class="task-list">' + list.map(taskCard).join('') + '</div>';
  }

  function render(event) {
    if (planReview?.eventId !== event.id) {
      planReview = { eventId: event.id, result: null, error: '', checking: false, saving: false, resolved: false,
      dismissed: {}, showDismissed: false, stale: false };
    }
    var visibleTasks = filtered(event);
    return '' +
      '<div class="workspace-panel" id="tasksPanel">' +
        budgetSummaryHtml(event) +
        statsHtml(event) +
        '<div class="toolbar">' +
          '<div class="search-field">' + ui.icon('search') + '<input type="search" id="taskSearch" placeholder="Search tasks…" value="' + ui.escapeHtml(filters.query) + '" aria-label="Search tasks"></div>' +
          '<select class="select-field" id="taskStatusFilter" aria-label="Filter tasks by status"><option value="all">All statuses</option>' +
            store.getTaskStatuses().map(function (s) { return '<option value="' + ui.escapeHtml(s) + '"' + (filters.status === s ? ' selected' : '') + '>' + ui.escapeHtml(s) + '</option>'; }).join('') + '</select>' +
          (canManageStatus(event) ? '<button type="button" class="btn btn--primary btn--sm" data-action="task-form-open">' + ui.icon('plus') + '<span>Add Task</span></button>' : '') +
        '</div>' +
        (canManageStatus(event) ? '<div id="taskPlanCheck" data-event-id="' + ui.escapeHtml(event.id) + '">' + planReviewHtml(planReview) + '</div>' : '') +
        '<div id="taskTimelineWrap">' + timelineHtml(event, visibleTasks) + '</div>' +
        '<div id="taskFormSlot">' + formHtml(event) + '</div>' +
        '<div id="taskListWrap">' + listHtml(event, visibleTasks) + '</div>' +
      '</div>';
  }

  function refreshViews(root, event) {
    var visibleTasks = filtered(event);
    var timeline = root && root.querySelector('#taskTimelineWrap');
    var list = root && root.querySelector('#taskListWrap');
    if (timeline) timeline.innerHTML = timelineHtml(event, visibleTasks);
    if (list) list.innerHTML = listHtml(event, visibleTasks);
    if (EP.ui) {
      if (timeline) EP.ui.hydrateIcons(timeline);
      if (list) EP.ui.hydrateIcons(list);
    }
  }

  function selectTimelineTask(id, root, event) {
    var task = store.getTask(id);
    if (!task || task.eventId !== event.id) return;
    var visibleTasks = filtered(event);
    if (!visibleTasks.some(function (item) { return item.id === task.id; })) return;
    selectedTaskId = task.id;
    refreshViews(root, event);
    var timeline = root.querySelector('#taskTimelineWrap');
    if (!timeline || !timeline.querySelectorAll) return;
    Array.prototype.some.call(timeline.querySelectorAll('[data-task-milestone]'), function (control) {
      if (control.getAttribute('data-task-milestone') !== task.id) return false;
      if (typeof control.focus === 'function') control.focus();
      return true;
    });
  }

  function init(root, event, refresh) {
    if (!root) return;
    planSlot = root.querySelector('#taskPlanCheck');
    var search = root.querySelector('#taskSearch');
    if (search) search.addEventListener('input', function () { filters.query = search.value; refreshViews(root, event); });
    var status = root.querySelector('#taskStatusFilter');
    if (status) status.addEventListener('change', function () { filters.status = status.value; refreshViews(root, event); });

    root.addEventListener('click', async function (e) {
      var milestone = e.target.closest('[data-task-milestone]');
      if (milestone && root.contains(milestone)) {
        selectTimelineTask(milestone.getAttribute('data-task-milestone'), root, event);
        return;
      }
      var action = e.target.closest('[data-action]');
      if (action) {
        var name = action.getAttribute('data-action');
        if (name === 'task-form-open' && canManageStatus(event) && !planReview.saving) { formOpen = true; editingId = null; suggestedTask = null; refresh(); return; }
        if (name === 'task-form-cancel') { formOpen = false; editingId = null; suggestedTask = null; refresh(); return; }
        if (name === 'task-plan-check' && canManageStatus(event) && !formOpen && !planReview.checking && !planReview.saving) {
          var review = planReview;
          review.checking = true;
          review.error = '';
          review.result = null;
          review.resolved = false;
          paintPlanReview(true);
          try {
            review.result = await store.checkPlan(event.id);
          } catch (error) {
            review.error = error.message;
          } finally {
            review.checking = false;
            if (review === planReview) paintPlanReview(planSlot?.contains(document.activeElement));
          }
          return;
        }
      }
      var dismiss = e.target.closest('[data-plan-dismiss]');
      if (dismiss && planReview.result) {
        planReview.dismissed[dismiss.dataset.planDismiss] = true;
        planReview.showDismissed = false;
        paintPlanReview();
        return;
      }
      var restore = e.target.closest('[data-plan-restore]');
      if (restore && planReview.result) {
        delete planReview.dismissed[restore.dataset.planRestore];
        paintPlanReview();
        return;
      }
      var showDismissed = e.target.closest('[data-plan-show-dismissed]');
      if (showDismissed && planReview.result) {
        planReview.showDismissed = showDismissed.dataset.planShowDismissed === 'true';
        paintPlanReview();
        return;
      }
      var planAction = e.target.closest('[data-plan-add], [data-plan-covered]');
      if (planAction && canManageStatus(event) && !formOpen && !planReview.saving) {
        var requirementId = planAction.dataset.planAdd || planAction.dataset.planCovered;
        var suggestion = planReview.result?.suggestions.find(function (item) { return item.requirementId === requirementId; });
        if (!suggestion) return;
        if (planAction.dataset.planAdd) {
          suggestedTask = suggestion;
          formOpen = true;
          editingId = null;
          refresh();
          document.getElementById('taskTitle')?.focus();
        } else {
          planReview.saving = true;
          paintPlanReview(true);
          try {
            await store.confirmPlanCoverage(event.id, requirementId, suggestion.existingTaskId);
            resolveSuggestion(requirementId);
            ui.toast('Requirement marked as covered');
          } catch (error) {
            ui.toast(error.message, 'warning');
          } finally {
            planReview.saving = false;
            paintPlanReview(!document.activeElement || document.activeElement === document.body || planSlot?.contains(document.activeElement));
          }
        }
        return;
      }
      var toggle = e.target.closest('[data-toggle-task]');
      if (toggle) {
        var taskToToggle = store.getTask(toggle.getAttribute('data-toggle-task'));
        if (!taskToToggle) return;
        if (taskToToggle.status !== 'Completed' && !global.confirm('Mark "' + taskToToggle.title + '" as completed?')) return;
        try {
          var t = await store.toggleTaskStatus(taskToToggle.id);
          ui.toast('Task marked ' + t.status.toLowerCase(), null, 'task-status');
          planReview.stale = true;
          paintPlanReview();
        } catch (error) { ui.toast(error.message, 'warning'); }
        return;
      }
      var edit = e.target.closest('[data-edit-task]');
      if (edit && canManageStatus(event) && !planReview.saving) { editingId = edit.getAttribute('data-edit-task'); suggestedTask = null; formOpen = true; refresh(); return; }
      var del = e.target.closest('[data-delete-task]');
      if (del) {
        var task = store.getTask(del.getAttribute('data-delete-task'));
        if (task && global.confirm('Delete "' + task.title + '"? This cannot be undone.')) {
          try {
            await store.deleteTask(task.id);
            ui.toast('Task deleted');
            planReview.stale = true;
            paintPlanReview();
          } catch (error) { ui.toast(error.message, 'warning'); }
        }
      }
    });

    var form = root.querySelector('#taskForm');
    if (!form) return;
    EP.components.assigneePicker.mount(form.querySelector('[data-assignee-picker]'), {
      selected: store.getTaskAssigneeIds(store.getTask(editingId)).map(function (id) {
        return store.getMember(id) || { id: id, name: 'Assigned member' };
      }),
      teammates: function () {
        var others = store.getTasksForEvent(event.id).filter(function (task) { return task.id !== editingId; });
        var ids = new Set(others.flatMap(store.getTaskAssigneeIds));
        return Array.from(ids, store.getMember).filter(Boolean);
      }
    });
    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      var data = new FormData(form);
      var assigneeIds = data.getAll('assigneeIds').map(String);
      var payload = {
        eventId: event.id,
        title: String(data.get('title') || '').trim(),
        description: String(data.get('description') || '').trim(),
        assigneeIds: assigneeIds,
        dueDate: String(data.get('dueDate') || ''),
        requiredForRegistration: data.has('requiredForRegistration'),
        budgetCents: store.parseCurrencyToCents(data.get('budget'))
      };
      if (!payload.title) { ui.toast('A task title is required', 'warning'); return; }
      var requirementId = suggestedTask?.requirementId;
      var submit = form.querySelector('[type="submit"]');
      submit.disabled = true;
      try {
        if (editingId) {
          await store.updateTask(editingId, payload);
          ui.toast('Task updated');
        } else {
          if (requirementId) {
            await store.addPlanTask(payload, requirementId);
            resolveSuggestion(requirementId);
          } else {
            await store.addTask(payload);
          }
          ui.toast('Task added');
        }
      } catch (error) {
        submit.disabled = false;
        ui.toast(error.message, 'warning');
        return;
      }
      editingId = null;
      formOpen = false;
      suggestedTask = null;
      planReview.stale = true;
      refresh();
    });
  }

  EP.components = EP.components || {};
  EP.components.tasks = { render: render, init: init, reset: reset };
})(window);
