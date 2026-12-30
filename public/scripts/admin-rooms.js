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
      return requireFile ? (i18n.photoRequiredClient || 'No file was selected for upload.') : '';
    }
    const ext = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
    const rawMime = (file.type || '').toLowerCase();
    const isAllowedExt = ALLOWED_EXTENSIONS.has(ext);
    const isAllowedMime = rawMime === '' ? isAllowedExt : ALLOWED_MIME_TYPES.has(rawMime);
    if (!(isAllowedExt && isAllowedMime)) {
      return i18n.photoTypeClient || 'JPEG, PNG, WebP only.';
    }
    if (file.size > MAX_IMAGE_BYTES) {
      return i18n.photoTooLargeClient || 'File exceeds 5 MB.';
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
        selectedEl.textContent = api.formatTemplate(i18n.photoSelectedTpl || ':name (:size)', {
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

  const resetRuleFormToCreate = () => {
    if (!ruleForm) {
      return;
    }

    clearRuleFormErrors();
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

    if (ruleFormTitle) ruleFormTitle.textContent = i18n.ruleFormAddTitle || 'Add rule';
    if (ruleSubmitBtn) ruleSubmitBtn.textContent = i18n.ruleSubmitAdd || 'Add rule';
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
      if (ruleTargetType) {
        ruleTargetType.focus();
      }
    });
  }

  document.querySelectorAll('a[data-action="edit-rule"]').forEach((editLink) => {
    editLink.addEventListener('click', (event) => {
      const rawRule = editLink.dataset.rule;
      if (!rawRule) {
        return;
      }

      let rule;
      try {
        rule = JSON.parse(rawRule);
      } catch {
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
      if (ruleRoomSelect && rule.room_id) {
        ruleRoomSelect.value = String(rule.room_id);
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
        ruleFormTitle.textContent = api.formatTemplate(i18n.ruleFormEditTitleTpl || 'Edit rule #:id', {
          id: rule.id || '',
        });
      }
      if (ruleSubmitBtn) {
        ruleSubmitBtn.textContent = i18n.ruleSubmitSave || 'Save rule';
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

  // Accessible delete booking rule confirmation dialog
  const deleteDialog = document.getElementById('admin-rule-delete-dialog');
  const deleteDialogMessage = document.getElementById('admin-rule-delete-dialog-message');
  const deleteDialogCancel = document.getElementById('admin-rule-delete-cancel');
  const deleteDialogConfirm = document.getElementById('admin-rule-delete-confirm');

  let pendingDeleteForm = null;
  let lastTriggerButton = null;

  document.querySelectorAll('form[data-rule-delete-form="1"]').forEach((formEl) => {
    formEl.addEventListener('submit', (event) => {
      if (!deleteDialog || typeof deleteDialog.showModal !== 'function') {
        return;
      }
      if (formEl.dataset.confirmed === '1') {
        return;
      }

      event.preventDefault();
      pendingDeleteForm = formEl;
      lastTriggerButton = formEl.querySelector('button[type="submit"]');

      if (deleteDialogMessage) {
        deleteDialogMessage.textContent = api.formatTemplate(i18n.ruleDeleteDialogMsgTpl || '', {
          rule: formEl.dataset.ruleLabel || '',
          scope: formEl.dataset.ruleScope || '',
        });
      }

      deleteDialog.showModal();
    });
  });

  if (deleteDialog) {
    if (deleteDialogCancel) {
      deleteDialogCancel.addEventListener('click', () => {
        if (deleteDialog.open) {
          deleteDialog.close();
        }
      });
    }

    if (deleteDialogConfirm) {
      deleteDialogConfirm.addEventListener('click', () => {
        if (pendingDeleteForm) {
          const targetForm = pendingDeleteForm;
          pendingDeleteForm = null;
          lastTriggerButton = null;
          targetForm.dataset.confirmed = '1';
          deleteDialog.close();
          targetForm.submit();
        }
      });
    }

    deleteDialog.addEventListener('close', () => {
      const trigger = lastTriggerButton;
      pendingDeleteForm = null;
      lastTriggerButton = null;
      if (trigger && document.contains(trigger) && typeof trigger.focus === 'function') {
        trigger.focus();
      }
    });
  }

  // Accessible room soft-deactivation confirmation dialog (ADM-02.3)
  const roomStatusDialog = document.getElementById('admin-room-status-dialog');
  const roomStatusMessage = document.getElementById('admin-room-status-dialog-message');
  const roomStatusCancel = document.getElementById('admin-room-status-cancel');
  const roomStatusConfirm = document.getElementById('admin-room-status-confirm');

  let pendingStatusForm = null;
  let lastStatusTrigger = null;
  const parseUpcomingCount = (formEl) => Math.max(0, Number.parseInt(formEl.dataset.upcomingCount || '0', 10) || 0);

  document.querySelectorAll('form[data-room-status-form]').forEach((formEl) => {
    formEl.addEventListener('submit', (event) => {
      if (formEl.dataset.desiredActive !== '0' || formEl.dataset.confirmed === '1') {
        return;
      }
      if (!roomStatusDialog || typeof roomStatusDialog.showModal !== 'function') {
        return;
      }

      event.preventDefault();
      pendingStatusForm = formEl;
      lastStatusTrigger = formEl.querySelector('button[type="submit"]');

      const roomName = formEl.dataset.roomName || '';
      const upcomingCount = parseUpcomingCount(formEl);

      if (roomStatusMessage) {
        if (upcomingCount > 0) {
          roomStatusMessage.textContent = api.formatTemplate(
            i18n.roomDeactivateDialogMsgBookingsTpl || '',
            { room: roomName, count: upcomingCount },
          );
        } else {
          roomStatusMessage.textContent = api.formatTemplate(
            i18n.roomDeactivateDialogMsgTpl || '',
            { room: roomName },
          );
        }
      }

      if (roomStatusConfirm) {
        roomStatusConfirm.textContent = upcomingCount > 0
          ? api.formatTemplate(i18n.roomDeactivateConfirmBookingsTpl || 'Deactivate (:count)', { count: upcomingCount })
          : (i18n.roomDeactivateConfirm || 'Deactivate room');
      }

      roomStatusDialog.showModal();
    });
  });

  if (roomStatusDialog) {
    if (roomStatusCancel) {
      roomStatusCancel.addEventListener('click', () => {
        if (roomStatusDialog.open) {
          roomStatusDialog.close();
        }
      });
    }

    if (roomStatusConfirm) {
      roomStatusConfirm.addEventListener('click', () => {
        if (pendingStatusForm) {
          const targetForm = pendingStatusForm;
          const upcomingCount = parseUpcomingCount(targetForm);
          const confirmInput = targetForm.querySelector('input[name="confirm_cancel_bookings"]');
          if (confirmInput) {
            confirmInput.value = upcomingCount > 0 ? '1' : '0';
          }
          pendingStatusForm = null;
          lastStatusTrigger = null;
          targetForm.dataset.confirmed = '1';
          roomStatusDialog.close();
          targetForm.submit();
        }
      });
    }

    roomStatusDialog.addEventListener('close', () => {
      const trigger = lastStatusTrigger;
      pendingStatusForm = null;
      lastStatusTrigger = null;
      if (trigger && document.contains(trigger) && typeof trigger.focus === 'function') {
        trigger.focus();
      }
    });
  }
})();
