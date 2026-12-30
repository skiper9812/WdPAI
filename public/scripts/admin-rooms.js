(() => {
  'use strict';

  const api = window.PortalApi;
  const pageRoot = document.getElementById('main-content');
  if (!api || !pageRoot) {
    return;
  }

  const i18n = api.readJsonDataset(pageRoot, 'i18n', {}) || {};
  const isGlobalAdmin = pageRoot.dataset.isGlobalAdmin === '1';
  const ownDormId = pageRoot.dataset.ownDormitoryId || '';

  const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
  const ALLOWED_MIME_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);
  const ALLOWED_EXTENSIONS = new Set(['jpg', 'jpeg', 'png', 'webp']);

  const filtersForm = document.getElementById('admin-rooms-filters-form');
  const filterCategory = document.getElementById('admin-rooms-filter-category');
  const filterAvailability = document.getElementById('admin-rooms-filter-availability');
  const filterDorm = document.getElementById('admin-rooms-filter-dormitory');

  if (filtersForm) {
    [filterCategory, filterAvailability, filterDorm].forEach((selectEl) => {
      if (selectEl && !selectEl.disabled) {
        selectEl.addEventListener('change', () => filtersForm.submit());
      }
    });
  }

  // Room photo preview & client-side file validation (ADM-02.2, ADM-03.4)
  const previewObjectUrls = new Map();

  const formatFileSize = (bytes) => {
    if (bytes >= 1024 * 1024) {
      return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    }
    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
  };

  const revokePreviewUrl = (roomId) => {
    const prevUrl = previewObjectUrls.get(roomId);
    if (prevUrl) {
      URL.revokeObjectURL(prevUrl);
      previewObjectUrls.delete(roomId);
    }
  };

  const getPhotoValidationError = (file, requireFile) => {
    if (!file) {
      return requireFile ? (i18n.photoRequiredClient || '') : '';
    }
    const ext = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
    const rawMime = (file.type || '').toLowerCase();
    const isAllowedExt = ALLOWED_EXTENSIONS.has(ext);
    const isAllowedMime = rawMime === '' ? isAllowedExt : ALLOWED_MIME_TYPES.has(rawMime);
    if (!(isAllowedExt && isAllowedMime)) {
      return i18n.photoTypeClient || '';
    }
    if (file.size > MAX_IMAGE_BYTES) {
      return i18n.photoTooLargeClient || '';
    }
    return '';
  };

  const setPhotoFieldError = (roomId, inputEl, errorEl, message) => {
    if (message !== '') {
      if (errorEl) {
        errorEl.textContent = message;
        errorEl.hidden = false;
      }
      inputEl.setAttribute('aria-invalid', 'true');
      inputEl.setAttribute('aria-describedby', `room-photo-hint-${roomId} room-photo-error-${roomId}`);
      return;
    }

    if (errorEl) {
      errorEl.hidden = true;
      errorEl.textContent = '';
    }
    inputEl.removeAttribute('aria-invalid');
    inputEl.setAttribute('aria-describedby', `room-photo-hint-${roomId}`);
  };

  document.querySelectorAll('input[data-room-photo-input]').forEach((inputEl) => {
    inputEl.addEventListener('change', () => {
      const roomId = inputEl.dataset.roomPhotoInput || '';
      const previewImg = document.querySelector(`img[data-room-preview="${CSS.escape(roomId)}"]`);
      const selectedEl = document.getElementById(`room-photo-selected-${roomId}`);
      const errorEl = document.getElementById(`room-photo-error-${roomId}`);

      revokePreviewUrl(roomId);
      setPhotoFieldError(roomId, inputEl, errorEl, '');

      const file = inputEl.files && inputEl.files[0] ? inputEl.files[0] : null;
      if (!file) {
        if (selectedEl) {
          selectedEl.hidden = true;
          selectedEl.textContent = '';
        }
        if (previewImg && previewImg.dataset.originalSrc) {
          previewImg.src = api.resolveSafeImageUrl(previewImg.dataset.originalSrc, '/img/room-tabletennis.jpg');
        }
        return;
      }

      const clientError = getPhotoValidationError(file, false);
      if (clientError !== '') {
        setPhotoFieldError(roomId, inputEl, errorEl, clientError);
        if (selectedEl) {
          selectedEl.hidden = true;
          selectedEl.textContent = '';
        }
        if (previewImg && previewImg.dataset.originalSrc) {
          previewImg.src = api.resolveSafeImageUrl(previewImg.dataset.originalSrc, '/img/room-tabletennis.jpg');
        }
        return;
      }

      if (selectedEl) {
        selectedEl.textContent = api.formatTemplate(i18n.photoSelectedTpl || '', {
          name: file.name,
          size: formatFileSize(file.size),
        });
        selectedEl.hidden = false;
      }

      if (previewImg && typeof URL !== 'undefined' && typeof URL.createObjectURL === 'function') {
        const objectUrl = URL.createObjectURL(file);
        previewObjectUrls.set(roomId, objectUrl);
        previewImg.src = objectUrl;
      }
    });
  });

  document.querySelectorAll('form[data-room-photo-form]').forEach((formEl) => {
    formEl.addEventListener('submit', (event) => {
      const roomId = formEl.dataset.roomPhotoForm || '';
      const inputEl = formEl.querySelector('input[data-room-photo-input]');
      if (!inputEl || inputEl.disabled) {
        return;
      }

      const errorEl = document.getElementById(`room-photo-error-${roomId}`);
      const file = inputEl.files && inputEl.files[0] ? inputEl.files[0] : null;
      const clientError = getPhotoValidationError(file, true);

      if (clientError !== '') {
        event.preventDefault();
        setPhotoFieldError(roomId, inputEl, errorEl, clientError);
        if (typeof inputEl.focus === 'function') {
          inputEl.focus();
        }
        return;
      }

      setPhotoFieldError(roomId, inputEl, errorEl, '');
    });
  });

  window.addEventListener('pagehide', () => {
    previewObjectUrls.forEach((url) => {
      URL.revokeObjectURL(url);
    });
    previewObjectUrls.clear();
  });

  // Booking rules form state & edit prefill
  const ruleFormSection = document.getElementById('booking-rule-form-section');
  const ruleForm = document.getElementById('admin-rule-form');
  const ruleFormTitle = document.getElementById('admin-rule-form-title');
  const ruleCancelEdit = document.getElementById('admin-rule-cancel-edit');
  const ruleIdInput = document.getElementById('rule-id-input');
  const ruleTargetType = document.getElementById('rule-target-type');
  const ruleDormGroup = document.getElementById('rule-dormitory-group');
  const ruleDormSelect = document.getElementById('rule-dormitory');
  const ruleCategoryGroup = document.getElementById('rule-category-group');
  const ruleCategorySelect = document.getElementById('rule-category');
  const ruleRoomGroup = document.getElementById('rule-room-group');
  const ruleRoomSelect = document.getElementById('rule-room-id');
  const ruleKeySelect = document.getElementById('rule-key-select');
  const ruleValueInput = document.getElementById('rule-value-input');
  const ruleValueHint = document.getElementById('rule-value-hint');
  const ruleBoolHelpers = document.getElementById('rule-bool-helpers');
  const ruleDescInput = document.getElementById('rule-description-input');
  const ruleActiveCheckbox = document.getElementById('rule-is-active');
  const ruleSubmitBtn = document.getElementById('admin-rule-submit-btn');
  const ruleFormErrorBanner = document.getElementById('admin-rule-form-error');

  const syncBoolHelperButtons = () => {
    if (!ruleBoolHelpers || !ruleValueInput) {
      return;
    }

    const currentVal = ruleValueInput.value.trim().toLowerCase();
    ruleBoolHelpers.querySelectorAll('button[data-bool-value]').forEach((btn) => {
      const btnVal = (btn.dataset.boolValue || '').toLowerCase();
      const isMatch = currentVal === btnVal;
      btn.classList.toggle('is-active', isMatch);
      btn.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
    });
  };

  const clearRuleFormErrors = () => {
    if (ruleFormErrorBanner) {
      ruleFormErrorBanner.hidden = true;
      ruleFormErrorBanner.textContent = '';
    }
    if (!ruleForm) {
      return;
    }
    ruleForm.querySelectorAll('[aria-invalid="true"]').forEach((fieldEl) => {
      fieldEl.removeAttribute('aria-invalid');
    });
    ruleForm.querySelectorAll('.admin-field-error').forEach((errEl) => {
      errEl.hidden = true;
      errEl.textContent = '';
    });
    if (ruleValueInput) {
      ruleValueInput.setAttribute('aria-describedby', 'rule-value-hint');
    }
  };

  const syncRuleTargetVisibility = () => {
    if (!ruleTargetType) {
      return;
    }

    const isRoomTarget = ruleTargetType.value === 'room';
    if (ruleDormGroup) ruleDormGroup.hidden = isRoomTarget;
    if (ruleCategoryGroup) ruleCategoryGroup.hidden = isRoomTarget;
    if (ruleRoomGroup) ruleRoomGroup.hidden = !isRoomTarget;

    if (ruleCategorySelect) ruleCategorySelect.disabled = isRoomTarget;
    if (ruleRoomSelect) ruleRoomSelect.disabled = !isRoomTarget;
    if (ruleDormSelect && isGlobalAdmin) ruleDormSelect.disabled = isRoomTarget;
  };

  const syncRuleKeyHint = () => {
    if (!ruleKeySelect) {
      return;
    }

    const key = ruleKeySelect.value;
    const hints = i18n.ruleHints && typeof i18n.ruleHints === 'object' ? i18n.ruleHints : {};
    if (ruleValueHint && hints[key]) {
      ruleValueHint.textContent = String(hints[key]);
    }

    const isBoolRule = key === 'restrict_to_resident_dormitory';
    if (ruleBoolHelpers) {
      ruleBoolHelpers.hidden = !isBoolRule;
    }
    syncBoolHelperButtons();
  };

  const clearInactiveRuleRoomOptions = () => {
    if (!ruleRoomSelect) {
      return;
    }
    ruleRoomSelect.querySelectorAll('option[data-inactive-rule-room="1"]').forEach((opt) => {
      opt.remove();
    });
  };

  const selectRuleRoomValue = (roomId, roomLabel = '') => {
    if (!ruleRoomSelect) {
      return;
    }

    clearInactiveRuleRoomOptions();
    const targetId = String(roomId || '');
    if (targetId === '') {
      ruleRoomSelect.value = '';
      return;
    }

    const hasOption = Array.from(ruleRoomSelect.options).some((opt) => opt.value === targetId);
    if (!hasOption) {
      const inactiveOption = document.createElement('option');
      inactiveOption.value = targetId;
      inactiveOption.dataset.inactiveRuleRoom = '1';
      inactiveOption.textContent = String(roomLabel || targetId);
      ruleRoomSelect.appendChild(inactiveOption);
    }

    ruleRoomSelect.value = targetId;
  };

  const resetRuleFormToCreate = () => {
    if (!ruleForm) {
      return;
    }

    clearRuleFormErrors();
    clearInactiveRuleRoomOptions();
    if (ruleIdInput) ruleIdInput.value = '';
    if (ruleTargetType) ruleTargetType.value = 'category';
    if (ruleDormSelect && isGlobalAdmin) ruleDormSelect.value = 'all';
    if (ruleDormSelect && !isGlobalAdmin && ownDormId !== '') ruleDormSelect.value = ownDormId;
    if (ruleCategorySelect) ruleCategorySelect.value = 'laundry';
    if (ruleRoomSelect) ruleRoomSelect.value = '';
    if (ruleKeySelect) ruleKeySelect.value = 'max_duration_hours';
    if (ruleValueInput) ruleValueInput.value = '';
    if (ruleDescInput) ruleDescInput.value = '';
    if (ruleActiveCheckbox) ruleActiveCheckbox.checked = true;

    if (ruleFormTitle) ruleFormTitle.textContent = i18n.ruleFormAddTitle || '';
    if (ruleSubmitBtn) ruleSubmitBtn.textContent = i18n.ruleSubmitAdd || '';
    if (ruleCancelEdit) ruleCancelEdit.hidden = true;

    syncRuleTargetVisibility();
    syncRuleKeyHint();
  };

  if (ruleTargetType) {
    ruleTargetType.addEventListener('change', syncRuleTargetVisibility);
    syncRuleTargetVisibility();
  }

  if (ruleKeySelect) {
    ruleKeySelect.addEventListener('change', syncRuleKeyHint);
    syncRuleKeyHint();
  }

  if (ruleValueInput) {
    ruleValueInput.addEventListener('input', syncBoolHelperButtons);
  }

  if (ruleBoolHelpers && ruleValueInput) {
    ruleBoolHelpers.addEventListener('click', (event) => {
      const btn = event.target.closest('button[data-bool-value]');
      if (!btn) {
        return;
      }
      ruleValueInput.value = btn.dataset.boolValue || 'true';
      syncBoolHelperButtons();
      ruleValueInput.focus();
    });
  }

  if (ruleCancelEdit) {
    ruleCancelEdit.addEventListener('click', (event) => {
      event.preventDefault();
      resetRuleFormToCreate();
      if (window.history && typeof window.history.replaceState === 'function') {
        const currentUrl = new URL(window.location.href);
        if (currentUrl.searchParams.has('edit_rule')) {
          currentUrl.searchParams.delete('edit_rule');
          window.history.replaceState(
            null,
            '',
            `${currentUrl.pathname}${currentUrl.search}${currentUrl.hash}`,
          );
        }
      }
      if (ruleTargetType) {
        ruleTargetType.focus();
      }
    });
  }

  document.querySelectorAll('a[data-action="edit-rule"]').forEach((editLink) => {
    editLink.addEventListener('click', (event) => {
      const rule = api.readJsonDataset(editLink, 'rule', null);
      if (!rule || typeof rule !== 'object') {
        return;
      }

      event.preventDefault();
      clearRuleFormErrors();

      if (ruleIdInput) ruleIdInput.value = String(rule.id || '');
      if (ruleTargetType) ruleTargetType.value = rule.target_type === 'room' ? 'room' : 'category';
      if (ruleDormSelect && isGlobalAdmin) {
        ruleDormSelect.value = rule.dormitory_id ? String(rule.dormitory_id) : 'all';
      }
      if (ruleCategorySelect && rule.category) {
        ruleCategorySelect.value = String(rule.category);
      }
      if (ruleRoomSelect) {
        selectRuleRoomValue(rule.room_id || '', rule.room_label || '');
      }
      if (ruleKeySelect && rule.rule_key) {
        ruleKeySelect.value = String(rule.rule_key);
      }
      if (ruleValueInput) {
        ruleValueInput.value = String(rule.rule_value || '');
      }
      if (ruleDescInput) {
        ruleDescInput.value = String(rule.description || '');
      }
      if (ruleActiveCheckbox) {
        ruleActiveCheckbox.checked = Boolean(rule.is_active);
      }

      if (ruleFormTitle) {
        ruleFormTitle.textContent = api.formatTemplate(i18n.ruleFormEditTitleTpl || '', {
          id: rule.id || '',
        });
      }
      if (ruleSubmitBtn) {
        ruleSubmitBtn.textContent = i18n.ruleSubmitSave || '';
      }
      if (ruleCancelEdit) {
        ruleCancelEdit.hidden = false;
      }

      syncRuleTargetVisibility();
      syncRuleKeyHint();

      if (ruleFormSection && typeof ruleFormSection.scrollIntoView === 'function') {
        ruleFormSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      if (ruleValueInput && typeof ruleValueInput.focus === 'function') {
        ruleValueInput.focus();
      }
    });
  });

  // Shared accessible confirmation dialog wiring
  const wireConfirmationDialog = ({ dialog, cancelBtn, confirmBtn, onConfirm = null }) => {
    if (!dialog || typeof dialog.showModal !== 'function') {
      return null;
    }

    let pendingForm = null;
    let lastTrigger = null;

    if (cancelBtn) {
      cancelBtn.addEventListener('click', () => {
        if (dialog.open) {
          dialog.close();
        }
      });
    }

    if (confirmBtn) {
      confirmBtn.addEventListener('click', () => {
        if (!pendingForm) {
          return;
        }
        const targetForm = pendingForm;
        if (typeof onConfirm === 'function') {
          onConfirm(targetForm);
        }
        pendingForm = null;
        lastTrigger = null;
        targetForm.dataset.confirmed = '1';
        dialog.close();
        targetForm.submit();
      });
    }

    dialog.addEventListener('close', () => {
      const trigger = lastTrigger;
      pendingForm = null;
      lastTrigger = null;
      if (trigger && document.contains(trigger) && typeof trigger.focus === 'function') {
        trigger.focus();
      }
    });

    return (formEl) => {
      pendingForm = formEl;
      lastTrigger = formEl.querySelector('button[type="submit"]');
      dialog.showModal();
    };
  };

  // Accessible delete booking rule confirmation dialog
  const deleteDialogMessage = document.getElementById('admin-rule-delete-dialog-message');
  const openDeleteDialog = wireConfirmationDialog({
    dialog: document.getElementById('admin-rule-delete-dialog'),
    cancelBtn: document.getElementById('admin-rule-delete-cancel'),
    confirmBtn: document.getElementById('admin-rule-delete-confirm'),
  });

  if (openDeleteDialog) {
    document.querySelectorAll('form[data-rule-delete-form="1"]').forEach((formEl) => {
      formEl.addEventListener('submit', (event) => {
        if (formEl.dataset.confirmed === '1') {
          return;
        }

        event.preventDefault();
        if (deleteDialogMessage) {
          deleteDialogMessage.textContent = api.formatTemplate(i18n.ruleDeleteDialogMsgTpl || '', {
            rule: formEl.dataset.ruleLabel || '',
            scope: formEl.dataset.ruleScope || '',
          });
        }
        openDeleteDialog(formEl);
      });
    });
  }

  // Accessible room soft-deactivation confirmation dialog (ADM-02.3)
  const roomStatusMessage = document.getElementById('admin-room-status-dialog-message');
  const roomStatusConfirm = document.getElementById('admin-room-status-confirm');
  const parseUpcomingCount = (formEl) => Math.max(0, Number.parseInt(formEl.dataset.upcomingCount || '0', 10) || 0);

  const openRoomStatusDialog = wireConfirmationDialog({
    dialog: document.getElementById('admin-room-status-dialog'),
    cancelBtn: document.getElementById('admin-room-status-cancel'),
    confirmBtn: roomStatusConfirm,
    onConfirm: (targetForm) => {
      const upcomingCount = parseUpcomingCount(targetForm);
      const confirmInput = targetForm.querySelector('input[name="confirm_cancel_bookings"]');
      if (confirmInput) {
        confirmInput.value = upcomingCount > 0 ? '1' : '0';
      }
    },
  });

  if (openRoomStatusDialog) {
    document.querySelectorAll('form[data-room-status-form]').forEach((formEl) => {
      formEl.addEventListener('submit', (event) => {
        if (formEl.dataset.desiredActive !== '0' || formEl.dataset.confirmed === '1') {
          return;
        }

        event.preventDefault();
        const roomName = formEl.dataset.roomName || '';
        const upcomingCount = parseUpcomingCount(formEl);

        if (roomStatusMessage) {
          roomStatusMessage.textContent = upcomingCount > 0
            ? api.formatTemplate(i18n.roomDeactivateDialogMsgBookingsTpl || '', { room: roomName, count: upcomingCount })
            : api.formatTemplate(i18n.roomDeactivateDialogMsgTpl || '', { room: roomName });
        }

        if (roomStatusConfirm) {
          roomStatusConfirm.textContent = upcomingCount > 0
            ? api.formatTemplate(i18n.roomDeactivateConfirmBookingsTpl || '', { count: upcomingCount })
            : (i18n.roomDeactivateConfirm || '');
        }

        openRoomStatusDialog(formEl);
      });
    });
  }
})();
