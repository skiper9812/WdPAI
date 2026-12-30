(() => {
  'use strict';

  const api = window.PortalApi;
  const pageRoot = document.getElementById('main-content');
  if (!api || !pageRoot) {
    return;
  }

  const i18n = api.readJsonDataset(pageRoot, 'i18n', {}) || {};
  const initialPayload = api.readJsonDataset(pageRoot, 'initialPayload', { items: [], meta: {} }) || { items: [], meta: {} };
  const initialFilters = api.readJsonDataset(pageRoot, 'initialFilters', {}) || {};
  const isGlobalAdmin = pageRoot.dataset.isGlobalAdmin === '1';

  const state = {
    items: Array.isArray(initialPayload.items) ? initialPayload.items : [],
    meta: initialPayload.meta && typeof initialPayload.meta === 'object' ? initialPayload.meta : {},
    filters: {
      q: typeof initialFilters.q === 'string' ? initialFilters.q : '',
      status: typeof initialFilters.status === 'string' ? initialFilters.status : 'all',
      role: typeof initialFilters.role === 'string' ? initialFilters.role : (isGlobalAdmin ? 'all' : 'student'),
      dormitory: typeof initialFilters.dormitory === 'string' ? initialFilters.dormitory : 'all',
      page: Number(initialFilters.page) || 1,
      per_page: Number(initialFilters.per_page) || 10,
    },
    pendingBlockUser: null,
    pendingBlockNextState: true,
    pendingDeleteUser: null,
    lastTriggerEl: null,
    suppressCloseFocusRestore: false,
  };

  const els = {
    statTotal: document.getElementById('admin-stat-total'),
    statActive: document.getElementById('admin-stat-active'),
    statBlocked: document.getElementById('admin-stat-blocked'),
    filteredCount: document.getElementById('admin-filtered-count'),
    feedback: document.getElementById('admin-feedback'),
    filtersForm: document.getElementById('admin-filters-form'),
    searchInput: document.getElementById('admin-search'),
    statusSelect: document.getElementById('admin-filter-status'),
    roleSelect: document.getElementById('admin-filter-role'),
    dormSelect: document.getElementById('admin-filter-dormitory'),
    region: document.getElementById('admin-users-region'),
    loadingState: document.getElementById('admin-loading-state'),
    errorState: document.getElementById('admin-error-state'),
    retryBtn: document.getElementById('admin-retry-btn'),
    emptyState: document.getElementById('admin-empty-state'),
    resetFiltersBtn: document.getElementById('admin-reset-filters-btn'),
    tableWrap: document.getElementById('admin-table-wrap'),
    tbody: document.getElementById('admin-users-tbody'),
    paginationSummary: document.getElementById('admin-pagination-summary'),
    pagePrev: document.getElementById('admin-page-prev'),
    pageNext: document.getElementById('admin-page-next'),
    pageNumbers: document.getElementById('admin-page-numbers'),
    blockDialog: document.getElementById('admin-block-dialog'),
    blockForm: document.getElementById('admin-block-form'),
    blockTitle: document.getElementById('admin-block-dialog-title'),
    blockMessage: document.getElementById('admin-block-dialog-message'),
    blockIcon: document.getElementById('admin-block-dialog-icon'),
    blockReasonGroup: document.getElementById('admin-block-reason-group'),
    blockReasonInput: document.getElementById('admin-block-reason'),
    blockError: document.getElementById('admin-block-error'),
    blockCancel: document.getElementById('admin-block-cancel'),
    blockConfirm: document.getElementById('admin-block-confirm'),
    deleteDialog: document.getElementById('admin-delete-dialog'),
    deleteForm: document.getElementById('admin-delete-form'),
    deleteMessage: document.getElementById('admin-delete-dialog-message'),
    deleteError: document.getElementById('admin-delete-error'),
    deleteCancel: document.getElementById('admin-delete-cancel'),
    deleteConfirm: document.getElementById('admin-delete-confirm'),
  };

  const listChannel = api.createRequestChannel();
  let searchDebounceTimer = null;

  const fallbackMessages = {
    network: i18n.errorNetwork || '',
    unauthenticated: i18n.errorUnauthenticated || '',
    generic: i18n.errorNetwork || '',
  };

  const findUserById = (userId) => state.items.find((item) => Number(item.id) === Number(userId)) || null;

  const formatDormLabel = (user) => {
    const code = (user.dormitory_code || '').trim();
    const name = (user.dormitory_name || '').trim();
    let label = `${code} ${name}`.trim();
    if (!label) {
      label = i18n.noDorm || '—';
    }
    const room = (user.room_number || '').trim();
    if (room) {
      label += ` · ${api.formatTemplate(i18n.roomShortTpl || ':room', { room })}`;
    }
    return label;
  };

  const updateUrl = () => {
    const params = new URLSearchParams();
    if (state.filters.q.trim() !== '') {
      params.set('q', state.filters.q.trim());
    }
    if (state.filters.status && state.filters.status !== 'all') {
      params.set('status', state.filters.status);
    }
    if (isGlobalAdmin && state.filters.role && state.filters.role !== 'all') {
      params.set('role', state.filters.role);
    }
    if (isGlobalAdmin && state.filters.dormitory && state.filters.dormitory !== 'all') {
      params.set('dormitory', state.filters.dormitory);
    }
    if (state.filters.page > 1) {
      params.set('page', String(state.filters.page));
    }

    const qs = params.toString();
    const nextUrl = qs ? `/admin/users?${qs}` : '/admin/users';
    window.history.replaceState(null, '', nextUrl);
  };

  const showViewState = (mode) => {
    if (els.loadingState) els.loadingState.hidden = mode !== 'loading';
    if (els.errorState) els.errorState.hidden = mode !== 'error';
    if (els.emptyState) els.emptyState.hidden = mode !== 'empty';
    if (els.tableWrap) els.tableWrap.hidden = mode !== 'ready';
    api.setBusy(els.region, mode === 'loading');
  };

  const renderSummary = () => {
    const summary = (state.meta && state.meta.summary) ? state.meta.summary : {};
    if (els.statTotal) els.statTotal.textContent = String(summary.total ?? 0);
    if (els.statActive) els.statActive.textContent = String(summary.active ?? 0);
    if (els.statBlocked) els.statBlocked.textContent = String(summary.blocked ?? 0);

    const totalFiltered = Number(state.meta.total ?? state.items.length);
    if (els.filteredCount) {
      els.filteredCount.textContent = String(totalFiltered);
      els.filteredCount.setAttribute(
        'aria-label',
        api.formatTemplate(i18n.listCountAriaTpl || ':count', { count: totalFiltered }),
      );
    }
  };

  const renderPagination = () => {
    const total = Number(state.meta.total ?? 0);
    const page = Math.max(1, Number(state.meta.page ?? 1));
    const perPage = Math.max(1, Number(state.meta.per_page ?? 10));
    const totalPages = Math.max(1, Number(state.meta.total_pages ?? 1));

    if (els.paginationSummary) {
      if (total === 0) {
        els.paginationSummary.textContent = i18n.paginationSummaryZero || '0';
      } else {
        const from = (page - 1) * perPage + 1;
        const to = Math.min(total, from + state.items.length - 1);
        els.paginationSummary.textContent = api.formatTemplate(
          i18n.paginationSummaryTpl || ':from–:to / :total',
          { from, to, total },
        );
      }
    }

    if (els.pagePrev) {
      els.pagePrev.disabled = page <= 1;
    }
    if (els.pageNext) {
      els.pageNext.disabled = page >= totalPages;
    }

    if (els.pageNumbers) {
      const buttons = [];
      for (let p = 1; p <= totalPages; p += 1) {
        const isCurrent = p === page;
        const btn = api.el('button', {
          type: 'button',
          className: `admin-page-btn${isCurrent ? ' is-active' : ''}`,
          text: String(p),
          dataset: { page: String(p) },
          attrs: {
            'aria-label': api.formatTemplate(i18n.paginationPageTpl || '', { page: p }),
            'aria-current': isCurrent ? 'page' : false,
          },
        });
        buttons.push(btn);
      }
      api.replaceChildren(els.pageNumbers, buttons);
    }
  };

  const buildUserRow = (user) => {
    const userId = Number(user.id);
    const isStaffIcon = user.role === 'administration' || user.role === 'admin';
    const isBlocked = Boolean(user.is_blocked);
    const blockedReason = (user.blocked_reason || '').trim();
    const roleOptions = i18n.roles && typeof i18n.roles === 'object' ? i18n.roles : {};

    const userCell = api.el(
      'td',
      { className: 'admin-cell admin-cell--user' },
      api.el(
        'div',
        { className: 'admin-user-identity' },
        api.el(
          'span',
          {
            className: `admin-role-icon${isStaffIcon ? ' admin-role-icon--staff' : ''}`,
            attrs: { 'aria-hidden': 'true' },
          },
          api.el('span', { className: `ikona-mask ${isStaffIcon ? 'ikona-shield' : 'ikona-user'}` }),
        ),
        api.el(
          'div',
          { className: 'admin-user-text' },
          api.el('span', { className: 'admin-user-name', text: user.full_name || '' }),
          api.el('span', { className: 'admin-user-email', text: user.email || i18n.emailMissing || '—' }),
        ),
      ),
    );

    const idCell = api.el(
      'td',
      { className: 'admin-cell admin-cell--id' },
      api.el('span', { className: 'admin-identifier-code', text: user.identifier || '' }),
    );

    let roleNode;
    if (user.can_change_role) {
      const selectEl = api.el('select', {
        className: 'admin-select admin-select--role',
        dataset: {
          action: 'change-role',
          userId: String(userId),
          currentRole: user.role || 'student',
        },
        attrs: {
          id: `admin-user-role-${userId}`,
          name: 'role',
          'aria-label': api.formatTemplate(i18n.roleSelectAriaTpl || ':name', { name: user.full_name || '' }),
        },
      });
      Object.entries(roleOptions).forEach(([rVal, rLabel]) => {
        const option = api.el('option', {
          text: String(rLabel),
          attrs: {
            value: rVal,
            selected: rVal === user.role ? 'selected' : false,
          },
        });
        selectEl.appendChild(option);
      });
      roleNode = api.el(
        'div',
        { className: 'admin-select-wrap admin-select-wrap--compact' },
        selectEl,
        api.el('span', { className: 'ikona-mask ikona-dropdown admin-select-chevron', attrs: { 'aria-hidden': 'true' } }),
      );
    } else {
      roleNode = api.el('span', {
        className: 'admin-cell-text',
        text: user.role_label || roleOptions[user.role] || user.role || '',
      });
    }
    const roleCell = api.el('td', { className: 'admin-cell admin-cell--role' }, roleNode);

    const dormCell = api.el(
      'td',
      { className: 'admin-cell admin-cell--dorm' },
      api.el('span', { className: 'admin-cell-text', text: formatDormLabel(user) }),
    );

    const statusChildren = [
      api.el(
        'span',
        { className: `admin-status-pill ${isBlocked ? 'admin-status-pill--blocked' : 'admin-status-pill--active'}` },
        api.el('span', { className: 'admin-status-dot', attrs: { 'aria-hidden': 'true' } }),
        api.el('span', { text: isBlocked ? (i18n.statusBlocked || '') : (i18n.statusActive || '') }),
      ),
    ];
    if (isBlocked && blockedReason) {
      statusChildren.push(
        api.el('span', {
          className: 'admin-blocked-reason',
          text: api.formatTemplate(i18n.blockedReasonTpl || ':reason', { reason: blockedReason }),
          attrs: { title: blockedReason },
        }),
      );
    }
    const statusCell = api.el(
      'td',
      { className: 'admin-cell admin-cell--status' },
      api.el('div', { className: 'admin-status-wrap' }, statusChildren),
    );

    const actionChildren = [];
    if (user.is_self) {
      actionChildren.push(api.el('span', { className: 'admin-self-badge', text: i18n.selfBadge || '' }));
    } else {
      if (user.can_block) {
        const blockLabel = api.el('span', { text: isBlocked ? (i18n.actionUnblock || '') : (i18n.actionBlock || '') });
        if (user.full_name) {
          blockLabel.appendChild(api.el('span', { className: 'sr-only', text: ` (${user.full_name})` }));
        }
        actionChildren.push(
          api.el(
            'button',
            {
              type: 'button',
              className: `admin-action-btn ${isBlocked ? 'admin-action-btn--unblock' : 'admin-action-btn--block'}`,
              dataset: {
                action: isBlocked ? 'unblock' : 'block',
                userId: String(userId),
              },
            },
            api.el('span', {
              className: `ikona-mask ${isBlocked ? 'ikona-unlock' : 'ikona-lock'}`,
              attrs: { 'aria-hidden': 'true' },
            }),
            blockLabel,
          ),
        );
      }
      if (user.can_delete) {
        const deleteLabel = api.el('span', { text: i18n.actionDelete || '' });
        if (user.full_name) {
          deleteLabel.appendChild(api.el('span', { className: 'sr-only', text: ` (${user.full_name})` }));
        }
        actionChildren.push(
          api.el(
            'button',
            {
              type: 'button',
              className: 'admin-action-btn admin-action-btn--delete',
              dataset: {
                action: 'delete',
                userId: String(userId),
              },
            },
            api.el('span', { className: 'ikona-mask ikona-trash', attrs: { 'aria-hidden': 'true' } }),
            deleteLabel,
          ),
        );
      }
    }

    const actionsCell = api.el(
      'td',
      { className: 'admin-cell admin-cell--actions' },
      api.el('div', { className: 'admin-row-actions' }, actionChildren),
    );

    return api.el(
      'tr',
      { className: 'admin-user-row', dataset: { userId: String(userId) } },
      userCell,
      idCell,
      roleCell,
      dormCell,
      statusCell,
      actionsCell,
    );
  };

  const renderRows = () => {
    renderSummary();
    renderPagination();

    if (!els.tbody) {
      return;
    }

    if (state.items.length === 0) {
      api.replaceChildren(els.tbody, []);
      showViewState('empty');
      return;
    }

    api.replaceChildren(els.tbody, state.items.map(buildUserRow));
    showViewState('ready');
  };

  const handleApiFailure = (error, targetFeedbackEl) => {
    if (error && error.status === 401) {
      window.location.href = '/login';
      return;
    }

    const message = (error && error.message) ? error.message : (i18n.errorNetwork || '');
    if (targetFeedbackEl) {
      if (targetFeedbackEl === els.feedback) {
        api.showFeedback(els.feedback, 'error', message);
      } else {
        targetFeedbackEl.textContent = message;
        targetFeedbackEl.hidden = false;
      }
    }
  };

  const fetchUsers = async ({ clearBanner = false } = {}) => {
    if (clearBanner) {
      api.clearFeedback(els.feedback);
    }

    const signal = listChannel.nextSignal();
    showViewState('loading');

    const query = {
      page: state.filters.page,
      per_page: state.filters.per_page,
      status: state.filters.status,
    };
    if (state.filters.q.trim() !== '') {
      query.q = state.filters.q.trim();
    }
    if (isGlobalAdmin) {
      if (state.filters.role && state.filters.role !== 'all') {
        query.role = state.filters.role;
      }
      if (state.filters.dormitory && state.filters.dormitory !== 'all') {
        query.dormitory = state.filters.dormitory;
      }
    }

    try {
      const response = await api.get('/api/admin/users', {
        query,
        signal,
        fallbackMessages,
      });

      if (!listChannel.isCurrent(signal)) {
        return;
      }

      state.items = Array.isArray(response.data) ? response.data : [];
      state.meta = response.meta && typeof response.meta === 'object' ? response.meta : {};
      state.filters.page = Number(state.meta.page ?? state.filters.page) || 1;
      updateUrl();
      renderRows();
    } catch (error) {
      if (api.isAbortError(error) || !listChannel.isCurrent(signal)) {
        return;
      }
      if (error && error.status === 401) {
        window.location.href = '/login';
        return;
      }
      const msgEl = els.errorState ? els.errorState.querySelector('.ui-state-message') : null;
      if (msgEl && error && error.message) {
        msgEl.textContent = error.message;
      }
      showViewState('error');
    }
  };

  const restoreFocus = () => {
    if (state.suppressCloseFocusRestore) {
      state.suppressCloseFocusRestore = false;
      state.lastTriggerEl = null;
      return;
    }

    const trigger = state.lastTriggerEl;
    state.lastTriggerEl = null;
    if (trigger && typeof trigger.focus === 'function' && document.contains(trigger)) {
      trigger.focus();
    }
  };

  const focusFeedback = () => {
    if (els.feedback && !els.feedback.hidden && typeof els.feedback.focus === 'function') {
      els.feedback.focus();
    }
  };

  const clearBlockError = () => {
    if (els.blockError) {
      els.blockError.hidden = true;
      els.blockError.textContent = '';
    }
    if (els.blockReasonInput) {
      els.blockReasonInput.removeAttribute('aria-invalid');
      els.blockReasonInput.setAttribute('aria-describedby', 'admin-block-reason-hint');
    }
  };

  const openBlockDialog = (user, nextBlockedState, triggerEl) => {
    if (!els.blockDialog || typeof els.blockDialog.showModal !== 'function') {
      return;
    }

    state.pendingBlockUser = user;
    state.pendingBlockNextState = nextBlockedState;
    state.lastTriggerEl = triggerEl || null;
    state.suppressCloseFocusRestore = false;

    clearBlockError();
    if (els.blockReasonInput) {
      els.blockReasonInput.value = '';
    }
    if (els.blockReasonGroup) {
      els.blockReasonGroup.hidden = !nextBlockedState;
    }
    if (els.blockIcon) {
      els.blockIcon.className = `ikona-mask ${nextBlockedState ? 'ikona-lock' : 'ikona-unlock'}`;
    }
    if (els.blockTitle) {
      els.blockTitle.textContent = nextBlockedState
        ? (i18n.blockDialogTitle || '')
        : (i18n.unblockDialogTitle || '');
    }
    if (els.blockMessage) {
      els.blockMessage.textContent = api.formatTemplate(
        nextBlockedState ? (i18n.blockDialogMsgTpl || '') : (i18n.unblockDialogMsgTpl || ''),
        { name: user.full_name || '', id: user.identifier || String(user.id) },
      );
    }
    if (els.blockConfirm) {
      els.blockConfirm.textContent = nextBlockedState
        ? (i18n.blockDialogConfirm || '')
        : (i18n.unblockDialogConfirm || '');
    }

    els.blockDialog.showModal();
  };

  const openDeleteDialog = (user, triggerEl) => {
    if (!els.deleteDialog || typeof els.deleteDialog.showModal !== 'function') {
      return;
    }

    state.pendingDeleteUser = user;
    state.lastTriggerEl = triggerEl || null;
    state.suppressCloseFocusRestore = false;

    if (els.deleteError) {
      els.deleteError.hidden = true;
      els.deleteError.textContent = '';
    }
    if (els.deleteMessage) {
      els.deleteMessage.textContent = api.formatTemplate(i18n.deleteDialogMsgTpl || '', {
        name: user.full_name || '',
        email: user.email || i18n.emailMissing || '—',
        id: user.identifier || String(user.id),
      });
    }

    els.deleteDialog.showModal();
  };

  if (els.blockCancel && els.blockDialog) {
    els.blockCancel.addEventListener('click', () => els.blockDialog.close());
    els.blockDialog.addEventListener('close', restoreFocus);
  }
  if (els.deleteCancel && els.deleteDialog) {
    els.deleteCancel.addEventListener('click', () => els.deleteDialog.close());
    els.deleteDialog.addEventListener('close', restoreFocus);
  }

  if (els.blockForm) {
    els.blockForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const targetUser = state.pendingBlockUser;
      if (!targetUser) {
        return;
      }

      const nextBlocked = state.pendingBlockNextState;
      const reason = (nextBlocked && els.blockReasonInput) ? els.blockReasonInput.value.trim() : null;

      clearBlockError();
      if (els.blockConfirm) {
        els.blockConfirm.disabled = true;
      }

      try {
        await api.patch(
          `/api/admin/users/${encodeURIComponent(String(targetUser.id))}/block`,
          { is_blocked: nextBlocked, reason: reason || null },
          { fallbackMessages },
        );

        state.suppressCloseFocusRestore = true;
        els.blockDialog.close();
        api.showFeedback(
          els.feedback,
          'success',
          api.formatTemplate(
            nextBlocked ? (i18n.feedbackBlockedTpl || '') : (i18n.feedbackUnblockedTpl || ''),
            { name: targetUser.full_name || '' },
          ),
        );
        await fetchUsers();

        const refreshedBtn = els.tbody
          ? els.tbody.querySelector(
            `button[data-user-id="${CSS.escape(String(targetUser.id))}"][data-action="${nextBlocked ? 'unblock' : 'block'}"]`,
          )
          : null;
        if (refreshedBtn && typeof refreshedBtn.focus === 'function') {
          refreshedBtn.focus();
        } else {
          focusFeedback();
        }
      } catch (error) {
        if (els.blockReasonInput && error && error.fields && error.fields.reason) {
          els.blockReasonInput.setAttribute('aria-invalid', 'true');
          els.blockReasonInput.setAttribute('aria-describedby', 'admin-block-reason-hint admin-block-error');
        }
        handleApiFailure(error, els.blockError);
      } finally {
        if (els.blockConfirm) {
          els.blockConfirm.disabled = false;
        }
      }
    });
  }

  if (els.deleteForm) {
    els.deleteForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const targetUser = state.pendingDeleteUser;
      if (!targetUser) {
        return;
      }

      if (els.deleteError) {
        els.deleteError.hidden = true;
        els.deleteError.textContent = '';
      }
      if (els.deleteConfirm) {
        els.deleteConfirm.disabled = true;
      }

      try {
        await api.del(`/api/admin/users/${encodeURIComponent(String(targetUser.id))}`, {
          fallbackMessages,
        });

        state.suppressCloseFocusRestore = true;
        els.deleteDialog.close();
        api.showFeedback(
          els.feedback,
          'success',
          api.formatTemplate(i18n.feedbackDeletedTpl || '', { name: targetUser.full_name || '' }),
        );
        await fetchUsers();
        focusFeedback();
      } catch (error) {
        handleApiFailure(error, els.deleteError);
      } finally {
        if (els.deleteConfirm) {
          els.deleteConfirm.disabled = false;
        }
      }
    });
  }

  if (els.tbody) {
    els.tbody.addEventListener('click', (event) => {
      const btn = event.target.closest('button[data-action]');
      if (!btn) {
        return;
      }

      const action = btn.dataset.action;
      const userId = Number(btn.dataset.userId);
      const user = findUserById(userId);
      if (!user) {
        return;
      }

      if (action === 'block') {
        openBlockDialog(user, true, btn);
      } else if (action === 'unblock') {
        openBlockDialog(user, false, btn);
      } else if (action === 'delete') {
        openDeleteDialog(user, btn);
      }
    });

    els.tbody.addEventListener('change', async (event) => {
      const selectEl = event.target.closest('select[data-action="change-role"]');
      if (!selectEl) {
        return;
      }

      const userId = Number(selectEl.dataset.userId);
      const previousRole = selectEl.dataset.currentRole || 'student';
      const nextRole = selectEl.value;
      const user = findUserById(userId);
      if (!user || nextRole === previousRole) {
        return;
      }

      api.clearFeedback(els.feedback);
      selectEl.disabled = true;

      let roleChanged = false;
      try {
        const response = await api.patch(
          `/api/admin/users/${encodeURIComponent(String(userId))}/role`,
          { role: nextRole },
          { fallbackMessages },
        );

        const updated = response.data;
        const roleLabels = i18n.roles && typeof i18n.roles === 'object' ? i18n.roles : {};
        api.showFeedback(
          els.feedback,
          'success',
          api.formatTemplate(i18n.feedbackRoleChangedTpl || '', {
            name: user.full_name || '',
            role: (updated && updated.role_label) || roleLabels[nextRole] || nextRole,
          }),
        );
        roleChanged = true;
        await fetchUsers();
      } catch (error) {
        selectEl.value = previousRole;
        handleApiFailure(error, els.feedback);
      } finally {
        selectEl.disabled = false;
        if (roleChanged) {
          const refreshedSelect = els.tbody
            ? els.tbody.querySelector(`select[data-action="change-role"][data-user-id="${CSS.escape(String(userId))}"]`)
            : null;
          if (refreshedSelect && typeof refreshedSelect.focus === 'function') {
            refreshedSelect.focus();
          } else {
            focusFeedback();
          }
        } else if (document.contains(selectEl) && typeof selectEl.focus === 'function') {
          selectEl.focus();
        }
      }
    });
  }

  if (els.filtersForm) {
    els.filtersForm.addEventListener('submit', (event) => {
      event.preventDefault();
      if (searchDebounceTimer) {
        window.clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
      }
      state.filters.q = els.searchInput ? els.searchInput.value : '';
      state.filters.page = 1;
      fetchUsers({ clearBanner: true });
    });
  }

  if (els.searchInput) {
    els.searchInput.addEventListener('input', () => {
      state.filters.q = els.searchInput.value;
      state.filters.page = 1;
      if (searchDebounceTimer) {
        window.clearTimeout(searchDebounceTimer);
      }
      searchDebounceTimer = window.setTimeout(() => {
        fetchUsers({ clearBanner: true });
      }, 260);
    });
  }

  if (els.statusSelect) {
    els.statusSelect.addEventListener('change', () => {
      state.filters.status = els.statusSelect.value;
      state.filters.page = 1;
      fetchUsers({ clearBanner: true });
    });
  }

  if (els.roleSelect && isGlobalAdmin) {
    els.roleSelect.addEventListener('change', () => {
      state.filters.role = els.roleSelect.value;
      state.filters.page = 1;
      fetchUsers({ clearBanner: true });
    });
  }

  if (els.dormSelect && isGlobalAdmin) {
    els.dormSelect.addEventListener('change', () => {
      state.filters.dormitory = els.dormSelect.value;
      state.filters.page = 1;
      fetchUsers({ clearBanner: true });
    });
  }

  if (els.resetFiltersBtn) {
    els.resetFiltersBtn.addEventListener('click', async () => {
      if (searchDebounceTimer) {
        window.clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
      }
      state.filters.q = '';
      state.filters.status = 'all';
      state.filters.role = isGlobalAdmin ? 'all' : 'student';
      state.filters.dormitory = isGlobalAdmin ? 'all' : state.filters.dormitory;
      state.filters.page = 1;

      if (els.searchInput) els.searchInput.value = '';
      if (els.statusSelect) els.statusSelect.value = 'all';
      if (isGlobalAdmin && els.roleSelect) els.roleSelect.value = 'all';
      if (isGlobalAdmin && els.dormSelect) els.dormSelect.value = 'all';

      await fetchUsers({ clearBanner: true });
      if (els.searchInput && typeof els.searchInput.focus === 'function') {
        els.searchInput.focus();
      }
    });
  }

  if (els.retryBtn) {
    els.retryBtn.addEventListener('click', async () => {
      await fetchUsers({ clearBanner: true });
      if (els.errorState && !els.errorState.hidden && typeof els.retryBtn.focus === 'function') {
        els.retryBtn.focus();
      } else if (els.emptyState && !els.emptyState.hidden && els.resetFiltersBtn && typeof els.resetFiltersBtn.focus === 'function') {
        els.resetFiltersBtn.focus();
      } else if (els.searchInput && typeof els.searchInput.focus === 'function') {
        els.searchInput.focus();
      }
    });
  }

  const restorePaginationFocus = (preferredEl, pageNumber = null) => {
    if (pageNumber !== null && els.pageNumbers) {
      const targetBtn = els.pageNumbers.querySelector(`button[data-page="${CSS.escape(String(pageNumber))}"]`);
      if (targetBtn && typeof targetBtn.focus === 'function') {
        targetBtn.focus();
        return;
      }
    }
    if (preferredEl && !preferredEl.disabled && typeof preferredEl.focus === 'function') {
      preferredEl.focus();
      return;
    }
    if (els.pageNumbers) {
      const activeBtn = els.pageNumbers.querySelector('button[aria-current="page"]');
      if (activeBtn && typeof activeBtn.focus === 'function') {
        activeBtn.focus();
      }
    }
  };

  if (els.pagePrev) {
    els.pagePrev.addEventListener('click', async () => {
      if (state.filters.page > 1) {
        state.filters.page -= 1;
        await fetchUsers();
        restorePaginationFocus(els.pagePrev);
      }
    });
  }

  if (els.pageNext) {
    els.pageNext.addEventListener('click', async () => {
      const totalPages = Math.max(1, Number(state.meta.total_pages ?? 1));
      if (state.filters.page < totalPages) {
        state.filters.page += 1;
        await fetchUsers();
        restorePaginationFocus(els.pageNext);
      }
    });
  }

  if (els.pageNumbers) {
    els.pageNumbers.addEventListener('click', async (event) => {
      const btn = event.target.closest('button[data-page]');
      if (!btn) {
        return;
      }
      const nextPage = Number(btn.dataset.page);
      if (nextPage > 0 && nextPage !== state.filters.page) {
        state.filters.page = nextPage;
        await fetchUsers();
        restorePaginationFocus(null, nextPage);
      }
    });
  }
})();
