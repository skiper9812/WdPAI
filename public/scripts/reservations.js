(() => {
  const root = document.getElementById('main-content');
  if (!root) {
    return;
  }

  let initialRooms = [];
  let initialDetails = null;
  let initialMyReservations = [];
  let initialDormReservations = [];
  let i18n = {};
  try {
    initialRooms = JSON.parse(root.dataset.rooms || '[]');
    initialDetails = JSON.parse(root.dataset.initialDetails || 'null');
    initialMyReservations = JSON.parse(root.dataset.myReservations || '[]');
    initialDormReservations = JSON.parse(root.dataset.dormReservations || '[]');
    i18n = JSON.parse(root.dataset.i18n || '{}');
  } catch {
    return;
  }

  const canBook = root.dataset.canBook !== '0';
  const canManageDorm = root.dataset.canManageDorm === '1';
  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrfToken = csrfMeta ? (csrfMeta.getAttribute('content') || '') : '';
  const docLang = document.documentElement.lang || undefined;

  const dormButtons = Array.from(document.querySelectorAll('[data-dorm-filter]'));
  const categoryButtons = Array.from(document.querySelectorAll('[data-category-filter]'));
  const dayTabs = Array.from(document.querySelectorAll('[data-day-id]'));
  const nextDayButton = document.getElementById('res-day-next');
  const slotsGrid = document.getElementById('res-slots-grid');
  const loadingIndicator = document.getElementById('res-loading-indicator');

  const roomImage = document.getElementById('res-room-image');
  const roomNumber = document.getElementById('res-room-number');
  const roomFloor = document.getElementById('res-room-floor');
  const roomDormTag = document.getElementById('res-room-dorm-tag');
  const roomHours = document.getElementById('res-room-hours');
  const roomTitle = document.getElementById('res-room-title');
  const roomDesc = document.getElementById('res-room-desc');
  const roomCapacity = document.getElementById('res-room-capacity');
  const roomDuration = document.getElementById('res-room-duration');
  const rulesCard = document.getElementById('res-rules-card');
  const rulesPreview = document.getElementById('res-rules-preview');
  const rulesList = document.getElementById('res-rules-list');
  const rulesMoreHint = document.getElementById('res-rules-more-hint');
  const rulesDialog = document.getElementById('res-rules-dialog');
  const rulesDialogList = document.getElementById('res-rules-dialog-list');
  const rulesDialogCloseBtn = document.getElementById('res-rules-dialog-close');
  const roomCard = document.getElementById('res-room-card');
  const scheduleCard = document.getElementById('res-schedule-card');
  const scheduleUnavailableNotice = document.getElementById('res-schedule-unavailable-notice');
  const scheduleUnavailableIcon = document.getElementById('res-schedule-unavailable-icon');
  const scheduleUnavailableTitle = document.getElementById('res-schedule-unavailable-title');
  const scheduleUnavailableMessage = document.getElementById('res-schedule-unavailable-message');
  const matchingRoomsSection = document.getElementById('res-matching-rooms');
  const matchingRoomsHeading = document.getElementById('res-matching-rooms-heading');
  const matchingRoomsGrid = document.getElementById('res-matching-rooms-grid');
  const emptyStateCard = document.getElementById('res-empty-state');
  const resetFiltersButton = document.getElementById('res-reset-filters-btn');
  const myReservationsList = document.getElementById('res-my-reservations-list');
  const scopeTabs = Array.from(document.querySelectorAll('[data-res-scope]'));
  const liveGrid = document.getElementById('res-live-grid');

  const summaryDorm = document.getElementById('res-summary-dorm');
  const summaryRoom = document.getElementById('res-summary-room');
  const summarySlot = document.getElementById('res-summary-slot');
  const summaryDuration = document.getElementById('res-summary-duration');

  const confirmForm = document.getElementById('res-confirm-form');
  const submitButton = document.getElementById('res-submit-btn');
  const coResidentInput = document.getElementById('co-resident-input');
  const termsCheckbox = document.getElementById('terms-accept');
  const feedbackBox = document.getElementById('res-feedback');
  const clearButton = document.getElementById('res-clear-btn');
  const cancelDialog = document.getElementById('res-cancel-dialog');
  const cancelDialogMessage = document.getElementById('res-cancel-dialog-message');
  const cancelDialogKeepBtn = document.getElementById('res-cancel-dialog-keep');
  const cancelDialogConfirmBtn = document.getElementById('res-cancel-dialog-confirm');

  let activeDormId = root.dataset.defaultDorm || 'all';
  let activeCategoryId = root.dataset.defaultCategory || 'all';
  let activeDate = root.dataset.activeDate || '';
  let activeDayIndex = 0;
  let activeResScope = root.dataset.defaultScope || 'mine';
  let roomsCache = Array.isArray(initialRooms) ? initialRooms : [];
  let campusRoomsCache = [...roomsCache];
  let activeRoom = initialDetails && initialDetails.room ? initialDetails.room : (roomsCache[0] || null);
  let currentSlots = initialDetails && Array.isArray(initialDetails.slots) ? initialDetails.slots : [];
  let selectedSlot = null;
  let myReservations = Array.isArray(initialMyReservations) ? initialMyReservations : [];
  let dormReservations = Array.isArray(initialDormReservations) ? initialDormReservations : [];
  let roomsAbortController = null;
  let detailsAbortController = null;
  let pendingCancelItem = null;
  let pendingCancelTrigger = null;
  let isCancelling = false;

  const getRoomStatus = (room) => room.availability || room.availability_status || 'available';

  const sortRoomsByAvailability = (rooms) => {
    const rank = { available: 0, full: 1, maintenance: 2 };
    return [...rooms].sort((a, b) => (rank[getRoomStatus(a)] ?? 0) - (rank[getRoomStatus(b)] ?? 0));
  };

  const setLoadingState = (isLoading, label = '') => {
    if (slotsGrid) {
      slotsGrid.setAttribute('aria-busy', isLoading ? 'true' : 'false');
    }
    if (matchingRoomsGrid) {
      matchingRoomsGrid.setAttribute('aria-busy', isLoading ? 'true' : 'false');
    }
    if (loadingIndicator) {
      if (isLoading && label) {
        loadingIndicator.textContent = label;
        loadingIndicator.hidden = false;
      } else {
        loadingIndicator.hidden = true;
        loadingIndicator.textContent = '';
      }
    }
  };

  const showFeedback = (type, message) => {
    if (!feedbackBox) {
      return;
    }
    feedbackBox.hidden = false;
    feedbackBox.className = `res-feedback res-feedback--${type}`;
    feedbackBox.setAttribute('role', type === 'error' ? 'alert' : 'status');
    feedbackBox.textContent = message;
  };

  const clearFeedback = () => {
    if (!feedbackBox) {
      return;
    }
    feedbackBox.hidden = true;
    feedbackBox.textContent = '';
  };

  const setActiveButton = (buttons, attrName, value, selectedAttr = 'aria-pressed') => {
    buttons.forEach((btn) => {
      const isMatch = btn.getAttribute(attrName) === value;
      btn.classList.toggle('is-selected', isMatch);
      btn.setAttribute(selectedAttr, isMatch ? 'true' : 'false');
    });
  };

  const apiFetch = async (url, options = {}) => {
    const headers = {
      Accept: 'application/json',
      ...(options.headers || {}),
    };

    const method = (options.method || 'GET').toUpperCase();
    if (method !== 'GET' && method !== 'HEAD') {
      headers['X-CSRF-Token'] = csrfToken;
    }

    const response = await fetch(url, {
      credentials: 'same-origin',
      ...options,
      method,
      headers,
    });

    if (response.status === 204) {
      return { ok: true, status: 204, data: null };
    }

    let payload = null;
    try {
      payload = await response.json();
    } catch {
      payload = null;
    }

    if (!response.ok) {
      const errorMessage = payload && payload.error && payload.error.message
        ? payload.error.message
        : (response.status === 401 ? (i18n.errorUnauthenticated || 'Session expired.') : (i18n.errorNetwork || 'Request failed.'));
      const errorCode = payload && payload.error && payload.error.code ? payload.error.code : 'request_failed';
      const err = new Error(errorMessage);
      err.status = response.status;
      err.code = errorCode;
      throw err;
    }

    return { ok: true, status: response.status, data: payload ? payload.data : null, meta: payload ? payload.meta : null };
  };

  const formatDurationLabel = (startsAt, endsAt) => {
    const startMs = Date.parse(startsAt);
    const endMs = Date.parse(endsAt);
    if (Number.isNaN(startMs) || Number.isNaN(endMs) || endMs <= startMs) {
      return i18n.durationNone || '—';
    }
    const hours = Math.round(((endMs - startMs) / 3600000) * 10) / 10;
    return (i18n.durationHoursTpl || ':hours h').replace(':hours', String(hours));
  };

  const formatReservationWindow = (startsAt, endsAt) => {
    const startDate = new Date(startsAt);
    const endDate = new Date(endsAt);
    if (Number.isNaN(startDate.getTime()) || Number.isNaN(endDate.getTime())) {
      return `${startsAt} – ${endsAt}`;
    }
    const datePart = startDate.toLocaleDateString(docLang, { day: '2-digit', month: '2-digit', year: 'numeric' });
    const startPart = startDate.toLocaleTimeString(docLang, { hour: '2-digit', minute: '2-digit' });
    const endPart = endDate.toLocaleTimeString(docLang, { hour: '2-digit', minute: '2-digit' });
    return `${datePart} • ${startPart} – ${endPart}`;
  };

  const updateRulesTruncation = () => {
    if (!rulesCard || !rulesPreview) {
      return;
    }

    const isOverflowing = rulesPreview.scrollHeight > rulesPreview.clientHeight + 2;
    rulesCard.classList.toggle('is-truncated', isOverflowing);

    if (rulesMoreHint) {
      rulesMoreHint.hidden = !isOverflowing;
    }

    if (isOverflowing) {
      rulesCard.setAttribute('role', 'button');
      rulesCard.setAttribute('tabindex', '0');
      rulesCard.setAttribute('aria-haspopup', 'dialog');
    } else {
      rulesCard.removeAttribute('role');
      rulesCard.removeAttribute('tabindex');
      rulesCard.removeAttribute('aria-haspopup');
    }
  };

  const openRulesDialog = () => {
    if (!rulesDialog || !rulesDialogList || !rulesList || typeof rulesDialog.showModal !== 'function') {
      return;
    }

    const fragment = document.createDocumentFragment();
    Array.from(rulesList.querySelectorAll('li')).forEach((sourceLi) => {
      const li = document.createElement('li');
      li.textContent = sourceLi.textContent || '';
      fragment.appendChild(li);
    });
    rulesDialogList.replaceChildren(fragment);
    rulesDialog.showModal();
  };

  const renderRules = (rules) => {
    if (!rulesList) {
      return;
    }
    const entries = rules && typeof rules === 'object' ? Object.values(rules) : [];
    const items = entries
      .map((entry) => (entry && entry.description ? String(entry.description).trim() : ''))
      .filter((desc) => desc !== '');

    const fragment = document.createDocumentFragment();
    const keyNoticeText = i18n.keyNotice ? String(i18n.keyNotice).trim() : '';
    if (keyNoticeText !== '') {
      const keyLi = document.createElement('li');
      keyLi.textContent = keyNoticeText;
      fragment.appendChild(keyLi);
    }

    if (items.length === 0) {
      const li = document.createElement('li');
      li.textContent = i18n.rulesEmpty || 'No additional limits.';
      fragment.appendChild(li);
    } else {
      items.forEach((desc) => {
        const li = document.createElement('li');
        li.textContent = desc;
        fragment.appendChild(li);
      });
    }
    rulesList.replaceChildren(fragment);
    updateRulesTruncation();
    window.requestAnimationFrame(updateRulesTruncation);
  };

  const renderRoom = (room, rules = null) => {
    activeRoom = room;
    const dormLabel = `${room.dormitory_code} ${room.dormitory_name}`.trim();
    const shortRoom = `${room.name} (${room.room_number})`;

    if (roomImage) {
      roomImage.src = room.photo_path || '/img/room-tabletennis.jpg';
      roomImage.alt = room.name;
    }
    if (roomNumber) {
      roomNumber.textContent = room.room_number;
    }
    if (roomFloor) {
      roomFloor.textContent = room.location;
    }
    if (roomDormTag) {
      roomDormTag.textContent = dormLabel.toUpperCase();
    }
    if (roomHours) {
      roomHours.textContent = i18n.roomHoursBadge || '08:00 - 22:00';
    }
    if (roomTitle) {
      roomTitle.textContent = room.name;
    }
    if (roomDesc) {
      roomDesc.textContent = room.description;
    }
    if (roomCapacity) {
      roomCapacity.textContent = (i18n.capacityTpl || 'Capacity: max :max').replace(':max', String(room.capacity));
    }
    if (roomDuration) {
      roomDuration.textContent = (i18n.slotDurationTpl || 'Slot: :minutes min').replace(':minutes', String(room.slot_minutes || 120));
    }
    if (rules !== null) {
      renderRules(rules);
    }
    if (summaryDorm) {
      summaryDorm.textContent = dormLabel;
    }
    if (summaryRoom) {
      summaryRoom.textContent = shortRoom;
    }
  };

  const updateSlotSummary = () => {
    const activeDayTab = dayTabs[activeDayIndex];
    const dayLabel = activeDayTab ? (activeDayTab.dataset.dayLabel || activeDayTab.textContent.trim()) : activeDate;

    if (!selectedSlot) {
      if (summarySlot) {
        summarySlot.textContent = i18n.slotNone || '—';
      }
      if (summaryDuration) {
        summaryDuration.textContent = i18n.durationNone || '—';
      }
      return;
    }

    if (summarySlot) {
      summarySlot.textContent = dayLabel ? `${dayLabel} • ${selectedSlot.label}` : selectedSlot.label;
    }
    if (summaryDuration) {
      summaryDuration.textContent = formatDurationLabel(selectedSlot.starts_at, selectedSlot.ends_at);
    }
  };

  const updateScheduleUnavailableNotice = (slots) => {
    if (!scheduleUnavailableNotice) {
      return;
    }

    const list = Array.isArray(slots) ? slots : [];
    const hasAvailableSlot = list.some((s) => (s.status || 'available') === 'available');
    const roomStatus = activeRoom ? getRoomStatus(activeRoom) : 'available';

    if (!activeRoom || (hasAvailableSlot && roomStatus !== 'maintenance')) {
      scheduleUnavailableNotice.hidden = true;
      return;
    }

    const isMaintenance = roomStatus === 'maintenance'
      || (list.length > 0 && list.every((s) => s.status === 'maintenance'));

    scheduleUnavailableNotice.hidden = false;
    scheduleUnavailableNotice.className = `res-schedule-notice ${
      isMaintenance ? 'res-schedule-notice--maintenance' : 'res-schedule-notice--full'
    }`;

    if (scheduleUnavailableIcon) {
      scheduleUnavailableIcon.className = `ikona-mask ${isMaintenance ? 'ikona-broom' : 'ikona-calendar'}`;
    }
    if (scheduleUnavailableTitle) {
      scheduleUnavailableTitle.textContent = isMaintenance
        ? (i18n.scheduleUnavailableMaintenanceTitle || 'Room out of service')
        : (i18n.scheduleUnavailableFullTitle || 'No available slots for this day');
    }
    if (scheduleUnavailableMessage) {
      scheduleUnavailableMessage.textContent = isMaintenance
        ? (i18n.scheduleUnavailableMaintenanceMessage || '')
        : (i18n.scheduleUnavailableFullMessage || '');
    }
  };

  const renderSlots = (slots) => {
    currentSlots = Array.isArray(slots) ? slots : [];
    if (!slotsGrid) {
      return;
    }

    const stillAvailable = selectedSlot
      ? currentSlots.find((s) => s.starts_at === selectedSlot.starts_at && s.status === 'available')
      : null;

    if (!stillAvailable && canBook) {
      selectedSlot = currentSlots.find((s) => s.status === 'available') || null;
    } else if (!canBook) {
      selectedSlot = null;
    } else {
      selectedSlot = stillAvailable;
    }

    const fragment = document.createDocumentFragment();

    currentSlots.forEach((slot) => {
      const rawStatus = slot.status || 'available';
      const isSelected = Boolean(canBook && selectedSlot && selectedSlot.starts_at === slot.starts_at && rawStatus === 'available');
      let uiState = 'available';
      if (rawStatus === 'booked') {
        uiState = 'occupied';
      } else if (rawStatus === 'maintenance' || rawStatus === 'past') {
        uiState = 'maintenance';
      } else if (isSelected) {
        uiState = 'selected';
      }

      const isDisabled = !canBook || uiState === 'occupied' || uiState === 'maintenance';

      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = `res-slot-card res-slot-card--${uiState}`;
      btn.dataset.startsAt = slot.starts_at;
      btn.dataset.endsAt = slot.ends_at;
      btn.dataset.slotTime = slot.label;
      btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
      if (isDisabled) {
        btn.disabled = true;
        btn.setAttribute('aria-disabled', 'true');
      }

      const top = document.createElement('div');
      top.className = 'res-slot-top';

      const timeSpan = document.createElement('span');
      timeSpan.className = 'res-slot-time';
      timeSpan.textContent = slot.label;

      const iconWrap = document.createElement('span');
      iconWrap.className = 'res-slot-state-icon';
      iconWrap.setAttribute('aria-hidden', 'true');
      const iconMask = document.createElement('span');
      if (uiState === 'selected') {
        iconMask.className = 'ikona-mask ikona-check';
      } else if (uiState === 'occupied') {
        iconMask.className = 'ikona-mask ikona-lock';
      } else if (uiState === 'maintenance') {
        iconMask.className = 'ikona-mask ikona-broom';
      } else {
        iconMask.className = 'ikona-mask ikona-plus';
      }
      iconWrap.appendChild(iconMask);
      top.append(timeSpan, iconWrap);

      const bottom = document.createElement('div');
      bottom.className = 'res-slot-bottom';

      const badge = document.createElement('span');
      badge.className = 'res-slot-badge';
      if (uiState === 'selected') {
        badge.textContent = i18n.slotSelectedBadge || 'SELECTED';
      } else if (rawStatus === 'booked' && slot.is_own) {
        badge.textContent = i18n.slotOwnBadge || 'Your booking';
      } else if (rawStatus === 'booked') {
        badge.textContent = i18n.slotOccupied || 'Booked';
      } else if (rawStatus === 'past') {
        badge.textContent = i18n.slotPast || 'Past';
      } else if (rawStatus === 'maintenance') {
        badge.textContent = i18n.slotMaintenance || 'Maintenance';
      } else {
        badge.textContent = i18n.slotAvailable || 'Available';
      }

      const sub = document.createElement('span');
      sub.className = 'res-slot-sub';
      if (uiState === 'selected') {
        sub.textContent = i18n.slotSelectedDesc || '';
      } else if (rawStatus === 'booked' && slot.is_own) {
        sub.textContent = i18n.slotOwnDesc || '';
      } else if (rawStatus === 'booked') {
        sub.textContent = i18n.slotOccupiedDesc || '';
      } else if (rawStatus === 'past') {
        sub.textContent = i18n.slotPastDesc || '';
      } else if (rawStatus === 'maintenance') {
        sub.textContent = i18n.slotMaintenanceDesc || '';
      } else {
        sub.textContent = i18n.slotClickToSelect || '';
      }

      bottom.append(badge, sub);
      btn.append(top, bottom);

      if (!isDisabled) {
        btn.addEventListener('click', () => {
          if (selectedSlot && selectedSlot.starts_at === slot.starts_at) {
            selectedSlot = null;
          } else {
            selectedSlot = slot;
          }
          renderSlots(currentSlots);
          clearFeedback();
        });
      }

      fragment.appendChild(btn);
    });

    slotsGrid.replaceChildren(fragment);
    updateScheduleUnavailableNotice(currentSlots);
    updateSlotSummary();
  };

  const renderMatchingRooms = (matches) => {
    if (!matchingRoomsSection || !matchingRoomsGrid) {
      return;
    }

    if (matches.length <= 1) {
      matchingRoomsSection.hidden = true;
      matchingRoomsGrid.replaceChildren();
      return;
    }

    matchingRoomsSection.hidden = false;
    if (matchingRoomsHeading) {
      matchingRoomsHeading.textContent = (i18n.matchingRoomsTpl || 'Available rooms (:count)')
        .replace(':count', String(matches.length));
    }

    const fragment = document.createDocumentFragment();
    matches.forEach((room) => {
      const status = getRoomStatus(room);
      const isUnavailable = status === 'full' || status === 'maintenance';
      const isSelected = Boolean(activeRoom && activeRoom.id === room.id);

      const option = document.createElement('button');
      option.type = 'button';
      option.className = `res-room-option res-room-option--${status}${isSelected ? ' is-selected' : ''}`;
      option.setAttribute('aria-pressed', isSelected ? 'true' : 'false');

      const top = document.createElement('div');
      top.className = 'res-room-option-top';

      const dormSpan = document.createElement('span');
      dormSpan.className = 'res-room-option-dorm';
      dormSpan.textContent = `${room.dormitory_code} ${room.dormitory_name}`.trim();

      const numSpan = document.createElement('span');
      numSpan.className = 'res-room-option-num';
      numSpan.textContent = room.room_number;

      top.append(dormSpan, numSpan);

      const titleSpan = document.createElement('span');
      titleSpan.className = 'res-room-option-title';
      titleSpan.textContent = room.name;

      option.append(top, titleSpan);

      if (isUnavailable) {
        option.title = status === 'maintenance'
          ? (i18n.roomStatusMaintenance || 'Out of service')
          : (i18n.roomStatusFull || 'Fully booked');
      }

      option.addEventListener('click', () => {
        loadRoomDetails(room.id, activeDate).catch((err) => {
          if (err.name !== 'AbortError') {
            showFeedback('error', err.message);
          }
        });
        clearFeedback();
      });

      fragment.appendChild(option);
    });

    matchingRoomsGrid.replaceChildren(fragment);
  };

  const renderLiveSpotlight = (rooms) => {
    if (!liveGrid) {
      return;
    }

    const candidates = Array.isArray(rooms) ? rooms : [];
    const preferredCodes = ['ds2-billiards', 'ds3-boardgames', 'ds4-laundry-1', 'ds1-cinema', 'ds4-tabletennis'];
    const picked = [];
    const seenIds = new Set();

    preferredCodes.forEach((code) => {
      if (picked.length >= 3) {
        return;
      }
      const match = candidates.find((r) => r.code === code);
      if (match && !seenIds.has(match.id)) {
        picked.push(match);
        seenIds.add(match.id);
      }
    });

    candidates.forEach((room) => {
      if (picked.length >= 3) {
        return;
      }
      if (!seenIds.has(room.id)) {
        picked.push(room);
        seenIds.add(room.id);
      }
    });

    const fragment = document.createDocumentFragment();
    picked.forEach((room, index) => {
      const card = document.createElement('article');
      card.className = 'res-live-card';

      const top = document.createElement('div');
      top.className = 'res-live-card-top';

      const locPill = document.createElement('span');
      locPill.className = 'res-pill res-pill--info';
      locPill.textContent = `${room.dormitory_code} ${room.dormitory_name} • ${room.room_number}`.trim();

      const status = getRoomStatus(room);
      const statusPill = document.createElement('span');
      if (status === 'available') {
        statusPill.className = 'res-pill res-pill--success';
        const free = room.free_slots_count ?? 0;
        const total = room.total_slots_count ?? 0;
        statusPill.textContent = `● ${(i18n.freeSlotsTpl || 'Free: :free/:total')
          .replace(':free', String(free))
          .replace(':total', String(total))}`;
      } else if (status === 'maintenance') {
        statusPill.className = 'res-pill res-pill--warning';
        statusPill.textContent = `● ${i18n.roomStatusMaintenance || 'Maintenance'}`;
      } else {
        statusPill.className = 'res-pill res-pill--warning';
        statusPill.textContent = `● ${i18n.noFreeSlotsBadge || 'Full'}`;
      }

      top.append(locPill, statusPill);

      const title = document.createElement('h3');
      title.className = 'res-live-card-title';
      title.textContent = room.name;

      const catLabels = i18n.catLabels || {};
      const catLabel = catLabels[room.category] || room.category;
      const desc = document.createElement('p');
      desc.className = 'res-live-card-desc';
      desc.textContent = (i18n.liveDynamicDescTpl || ':category • Max :capacity • :minutes min')
        .replace(':category', catLabel)
        .replace(':capacity', String(room.capacity))
        .replace(':minutes', String(room.slot_minutes || 120));

      const divider = document.createElement('div');
      divider.className = 'res-divider';
      divider.setAttribute('aria-hidden', 'true');

      const footer = document.createElement('div');
      footer.className = 'res-live-card-footer';

      const note = document.createElement('span');
      note.className = 'res-live-card-note';
      note.textContent = i18n.liveDynamicFooter || 'Open schedule';

      const cta = document.createElement('button');
      cta.type = 'button';
      cta.className = index === 2 ? 'res-live-cta res-live-cta--crimson' : 'res-live-cta';
      cta.textContent = i18n.liveDynamicCta || 'View schedule';
      cta.addEventListener('click', () => {
        activeDormId = room.dormitory_code;
        activeCategoryId = room.category;
        setActiveButton(dormButtons, 'data-dorm-filter', activeDormId, 'aria-pressed');
        setActiveButton(categoryButtons, 'data-category-filter', activeCategoryId, 'aria-pressed');
        fetchFilteredRooms(room.id).then(() => {
          if (roomCard) {
            roomCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
          }
        }).catch((err) => {
          if (err.name !== 'AbortError') {
            showFeedback('error', err.message);
          }
        });
      });

      footer.append(note, cta);
      card.append(top, title, desc, divider, footer);
      fragment.appendChild(card);
    });

    liveGrid.replaceChildren(fragment);
  };

  const renderReservationsList = () => {
    if (!myReservationsList) {
      return;
    }

    const items = activeResScope === 'dorm' ? dormReservations : myReservations;
    if (items.length === 0) {
      const emptyP = document.createElement('p');
      emptyP.className = 'res-my-empty';
      emptyP.textContent = activeResScope === 'dorm'
        ? (i18n.dormSectionEmpty || 'No active dormitory reservations.')
        : (i18n.mySectionEmpty || 'No active reservations.');
      myReservationsList.replaceChildren(emptyP);
      return;
    }

    const fragment = document.createDocumentFragment();
    items.forEach((item) => {
      const card = document.createElement('article');
      card.className = 'res-my-card';

      const header = document.createElement('div');
      header.className = 'res-my-card-header';

      const title = document.createElement('h3');
      title.className = 'res-my-card-title';
      title.textContent = item.room_name || `#${item.room_id}`;

      const dormPill = document.createElement('span');
      dormPill.className = 'res-pill res-pill--info';
      dormPill.textContent = `${item.dormitory_code || ''} • ${item.room_number || ''}`.trim();

      header.append(title, dormPill);

      const meta = document.createElement('div');
      meta.className = 'res-my-card-meta';

      const timeLine = document.createElement('span');
      timeLine.textContent = formatReservationWindow(item.starts_at, item.ends_at);
      meta.appendChild(timeLine);

      if (activeResScope === 'dorm' && item.user_full_name) {
        const residentLine = document.createElement('span');
        const roomSuffix = item.user_room_number ? ` (${item.user_room_number})` : '';
        residentLine.textContent = `${item.user_full_name}${roomSuffix}`;
        meta.appendChild(residentLine);
      }

      if (item.notes) {
        const notesLine = document.createElement('span');
        notesLine.textContent = item.notes;
        meta.appendChild(notesLine);
      }

      const footer = document.createElement('div');
      footer.className = 'res-my-card-footer';

      const pinSpan = document.createElement('span');
      pinSpan.className = 'res-my-pin';
      pinSpan.textContent = `${i18n.myPinLabel || 'Key PIN'}: ${item.key_pin || '—'}`;

      const cancelBtn = document.createElement('button');
      cancelBtn.type = 'button';
      cancelBtn.className = 'res-btn-cancel';
      cancelBtn.textContent = i18n.btnCancelBooking || 'Cancel booking';
      cancelBtn.addEventListener('click', () => {
        openCancelDialog(item, cancelBtn);
      });

      footer.append(pinSpan, cancelBtn);
      card.append(header, meta, footer);
      fragment.appendChild(card);
    });

    myReservationsList.replaceChildren(fragment);
  };

  const executeCancelReservation = async (item, triggerBtn) => {
    if (!item || isCancelling) {
      return;
    }
    isCancelling = true;
    if (triggerBtn) {
      triggerBtn.disabled = true;
    }
    if (cancelDialogKeepBtn) {
      cancelDialogKeepBtn.disabled = true;
    }
    if (cancelDialogConfirmBtn) {
      cancelDialogConfirmBtn.disabled = true;
    }

    try {
      await apiFetch(`/api/reservations/${item.id}`, { method: 'DELETE' });
      if (cancelDialog && cancelDialog.open) {
        cancelDialog.close('confirmed');
      }
      showFeedback('success', i18n.cancelSuccess || 'Reservation cancelled.');
      await refreshReservations();
      await fetchFilteredRooms(activeRoom ? activeRoom.id : null);
    } catch (err) {
      if (cancelDialog && cancelDialog.open) {
        cancelDialog.close('error');
      }
      if (triggerBtn) {
        triggerBtn.disabled = false;
      }
      showFeedback('error', err.message || i18n.errorNetwork || 'Error');
    } finally {
      isCancelling = false;
      if (cancelDialogKeepBtn) {
        cancelDialogKeepBtn.disabled = false;
      }
      if (cancelDialogConfirmBtn) {
        cancelDialogConfirmBtn.disabled = false;
      }
      pendingCancelItem = null;
      pendingCancelTrigger = null;
    }
  };

  const openCancelDialog = (item, triggerBtn) => {
    const roomLabel = item.room_name || `#${item.room_id}`;
    const slotLabel = formatReservationWindow(item.starts_at, item.ends_at);
    const message = (i18n.cancelConfirmMessageTpl || 'Are you sure you want to cancel the booking for :room (:slot)?')
      .replace(':room', roomLabel)
      .replace(':slot', slotLabel);

    if (!cancelDialog || typeof cancelDialog.showModal !== 'function') {
      if (window.confirm(message)) {
        executeCancelReservation(item, triggerBtn);
      }
      return;
    }

    pendingCancelItem = item;
    pendingCancelTrigger = triggerBtn || null;
    if (cancelDialogMessage) {
      cancelDialogMessage.textContent = message;
    }
    cancelDialog.showModal();
  };

  if (cancelDialog) {
    if (cancelDialogKeepBtn) {
      cancelDialogKeepBtn.addEventListener('click', () => {
        if (!isCancelling && cancelDialog.open) {
          cancelDialog.close('cancelled');
        }
      });
    }

    if (cancelDialogConfirmBtn) {
      cancelDialogConfirmBtn.addEventListener('click', () => {
        if (pendingCancelItem) {
          executeCancelReservation(pendingCancelItem, pendingCancelTrigger);
        }
      });
    }

    cancelDialog.addEventListener('click', (event) => {
      if (event.target === cancelDialog && !isCancelling && cancelDialog.open) {
        cancelDialog.close('backdrop');
      }
    });

    cancelDialog.addEventListener('cancel', (event) => {
      if (isCancelling) {
        event.preventDefault();
      }
    });

    cancelDialog.addEventListener('close', () => {
      const trigger = pendingCancelTrigger;
      const wasConfirming = isCancelling;
      if (!wasConfirming) {
        pendingCancelItem = null;
        pendingCancelTrigger = null;
        if (trigger && trigger.isConnected) {
          trigger.focus();
        }
      }
    });
  }

  if (rulesCard) {
    rulesCard.addEventListener('click', () => {
      if (rulesCard.classList.contains('is-truncated')) {
        openRulesDialog();
      }
    });

    rulesCard.addEventListener('keydown', (event) => {
      if ((event.key === 'Enter' || event.key === ' ') && rulesCard.classList.contains('is-truncated')) {
        event.preventDefault();
        openRulesDialog();
      }
    });
  }

  if (rulesDialog) {
    if (rulesDialogCloseBtn) {
      rulesDialogCloseBtn.addEventListener('click', () => {
        if (rulesDialog.open) {
          rulesDialog.close('closed');
        }
      });
    }

    rulesDialog.addEventListener('click', (event) => {
      if (event.target === rulesDialog && rulesDialog.open) {
        rulesDialog.close('backdrop');
      }
    });

    rulesDialog.addEventListener('close', () => {
      if (rulesCard && rulesCard.isConnected && rulesCard.classList.contains('is-truncated')) {
        rulesCard.focus();
      }
    });
  }

  window.addEventListener('resize', updateRulesTruncation);

  const refreshReservations = async () => {
    const tasks = [
      apiFetch('/api/reservations?scope=mine').then((res) => {
        myReservations = res.data || [];
      }),
    ];
    if (canManageDorm) {
      tasks.push(
        apiFetch('/api/reservations?scope=dorm').then((res) => {
          dormReservations = res.data || [];
        }),
      );
    }
    await Promise.all(tasks);
    renderReservationsList();
  };

  const loadRoomDetails = async (roomId, date) => {
    if (detailsAbortController) {
      detailsAbortController.abort();
    }
    detailsAbortController = new AbortController();
    setLoadingState(true, i18n.loadingSlots || 'Loading...');

    try {
      const res = await apiFetch(`/api/rooms/${roomId}?date=${encodeURIComponent(date)}`, {
        signal: detailsAbortController.signal,
      });
      if (!res.data || !res.data.room) {
        return;
      }
      renderRoom(res.data.room, res.data.rules || {});
      renderSlots(res.data.slots || []);
      const sorted = sortRoomsByAvailability(roomsCache);
      renderMatchingRooms(sorted);
    } finally {
      setLoadingState(false);
    }
  };

  const applyRoomsCatalog = async (rooms, preferredRoomId = null) => {
    roomsCache = Array.isArray(rooms) ? rooms : [];
    const sorted = sortRoomsByAvailability(roomsCache);
    const availableMatches = sorted.filter((r) => getRoomStatus(r) === 'available');

    if (sorted.length === 0) {
      activeRoom = null;
      selectedSlot = null;
      if (emptyStateCard) {
        emptyStateCard.hidden = false;
      }
      if (roomCard) {
        roomCard.hidden = true;
      }
      if (scheduleCard) {
        scheduleCard.hidden = true;
      }
      if (matchingRoomsSection) {
        matchingRoomsSection.hidden = true;
      }
      if (summaryDorm) {
        summaryDorm.textContent = '—';
      }
      if (summaryRoom) {
        summaryRoom.textContent = '—';
      }
      updateScheduleUnavailableNotice([]);
      updateSlotSummary();
      return;
    }

    if (emptyStateCard) {
      emptyStateCard.hidden = true;
    }
    if (roomCard) {
      roomCard.hidden = false;
    }
    if (scheduleCard) {
      scheduleCard.hidden = false;
    }

    let nextRoom = null;
    if (preferredRoomId !== null) {
      nextRoom = sorted.find((r) => r.id === preferredRoomId) || null;
    }
    if (!nextRoom && activeRoom) {
      nextRoom = availableMatches.find((r) => r.id === activeRoom.id) || null;
    }
    if (!nextRoom) {
      nextRoom = availableMatches[0] || sorted[0];
    }

    await loadRoomDetails(nextRoom.id, activeDate);
  };

  const fetchFilteredRooms = async (preferredRoomId = null) => {
    if (roomsAbortController) {
      roomsAbortController.abort();
    }
    roomsAbortController = new AbortController();
    setLoadingState(true, i18n.loadingRooms || 'Loading...');

    try {
      const params = new URLSearchParams();
      if (activeDormId && activeDormId !== 'all') {
        params.set('dormitory', activeDormId);
      }
      if (activeCategoryId && activeCategoryId !== 'all') {
        params.set('category', activeCategoryId);
      }
      if (activeDate) {
        params.set('date', activeDate);
      }

      const res = await apiFetch(`/api/rooms?${params.toString()}`, {
        signal: roomsAbortController.signal,
      });
      const fetchedRooms = res.data || [];

      if (activeDormId === 'all' && activeCategoryId === 'all') {
        campusRoomsCache = fetchedRooms;
        renderLiveSpotlight(campusRoomsCache);
      } else {
        apiFetch(`/api/rooms?date=${encodeURIComponent(activeDate)}`)
          .then((allRes) => {
            if (Array.isArray(allRes.data)) {
              campusRoomsCache = allRes.data;
              renderLiveSpotlight(campusRoomsCache);
            }
          })
          .catch(() => {});
      }

      await applyRoomsCatalog(fetchedRooms, preferredRoomId);
    } finally {
      setLoadingState(false);
    }
  };

  dormButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      activeDormId = btn.dataset.dormFilter || 'all';
      setActiveButton(dormButtons, 'data-dorm-filter', activeDormId, 'aria-pressed');
      clearFeedback();
      fetchFilteredRooms().catch((err) => {
        if (err.name !== 'AbortError') {
          showFeedback('error', err.message);
        }
      });
    });
  });

  categoryButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      activeCategoryId = btn.dataset.categoryFilter || 'all';
      setActiveButton(categoryButtons, 'data-category-filter', activeCategoryId, 'aria-pressed');
      clearFeedback();
      fetchFilteredRooms().catch((err) => {
        if (err.name !== 'AbortError') {
          showFeedback('error', err.message);
        }
      });
    });
  });

  if (resetFiltersButton) {
    resetFiltersButton.addEventListener('click', () => {
      activeCategoryId = 'all';
      setActiveButton(categoryButtons, 'data-category-filter', 'all', 'aria-pressed');
      clearFeedback();
      fetchFilteredRooms().catch((err) => {
        if (err.name !== 'AbortError') {
          showFeedback('error', err.message);
        }
      });
    });
  }

  dayTabs.forEach((tab, index) => {
    tab.addEventListener('click', () => {
      activeDayIndex = index;
      activeDate = tab.dataset.dayDate || activeDate;
      setActiveButton(dayTabs, 'data-day-id', tab.dataset.dayId || '', 'aria-selected');
      clearFeedback();
      fetchFilteredRooms(activeRoom ? activeRoom.id : null).catch((err) => {
        if (err.name !== 'AbortError') {
          showFeedback('error', err.message);
        }
      });
    });
  });

  if (nextDayButton && dayTabs.length > 0) {
    nextDayButton.addEventListener('click', () => {
      activeDayIndex = (activeDayIndex + 1) % dayTabs.length;
      const nextTab = dayTabs[activeDayIndex];
      activeDate = nextTab.dataset.dayDate || activeDate;
      setActiveButton(dayTabs, 'data-day-id', nextTab.dataset.dayId || '', 'aria-selected');
      clearFeedback();
      fetchFilteredRooms(activeRoom ? activeRoom.id : null).catch((err) => {
        if (err.name !== 'AbortError') {
          showFeedback('error', err.message);
        }
      });
    });
  }

  scopeTabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      const nextScope = tab.dataset.resScope || 'mine';
      if (nextScope === activeResScope) {
        return;
      }
      activeResScope = nextScope;
      setActiveButton(scopeTabs, 'data-res-scope', activeResScope, 'aria-selected');
      renderReservationsList();
      refreshReservations().catch((err) => {
        if (err.name !== 'AbortError') {
          showFeedback('error', err.message || i18n.errorNetwork || 'Request failed.');
        }
      });
    });
  });

  if (clearButton) {
    clearButton.addEventListener('click', () => {
      selectedSlot = null;
      renderSlots(currentSlots);
      if (coResidentInput) {
        coResidentInput.value = '';
      }
      showFeedback('info', i18n.clearedNotice || 'Selection cleared.');
    });
  }

  if (confirmForm) {
    confirmForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (!canBook) {
        return;
      }

      if (!activeRoom || !selectedSlot) {
        showFeedback('error', i18n.errSelectSlot || 'Please select a slot.');
        return;
      }

      if (termsCheckbox && !termsCheckbox.checked) {
        showFeedback('error', i18n.errAcceptTerms || 'Please accept regulations.');
        termsCheckbox.focus();
        return;
      }

      if (submitButton) {
        submitButton.disabled = true;
      }

      try {
        const res = await apiFetch('/api/reservations', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            room_id: activeRoom.id,
            starts_at: selectedSlot.starts_at,
            ends_at: selectedSlot.ends_at,
            notes: coResidentInput ? coResidentInput.value.trim() : '',
          }),
        });

        const created = res.data || {};
        const activeDayTab = dayTabs[activeDayIndex];
        const dayLabel = activeDayTab ? (activeDayTab.dataset.dayLabel || activeDayTab.textContent.trim()) : activeDate;
        const slotLabel = `${dayLabel} • ${selectedSlot.label}`;

        const msg = (i18n.bookingSuccessTpl || 'Booked :room (:slot). Key PIN: :pin')
          .replace(':room', activeRoom.name)
          .replace(':slot', slotLabel)
          .replace(':pin', created.key_pin || '----');

        if (coResidentInput) {
          coResidentInput.value = '';
        }

        selectedSlot = null;
        await refreshReservations();
        await fetchFilteredRooms(activeRoom.id);
        showFeedback('success', msg);
      } catch (err) {
        showFeedback('error', err.message || i18n.errorNetwork || 'Booking failed.');
        if (err.status === 409 && activeRoom) {
          loadRoomDetails(activeRoom.id, activeDate).catch(() => {});
        }
      } finally {
        if (submitButton && canBook) {
          submitButton.disabled = false;
        }
      }
    });
  }

  // Initial hydration from SSR payload (no extra network call on first paint)
  const initialFiltered = sortRoomsByAvailability(
    roomsCache.filter(
      (r) => (activeDormId === 'all' || r.dormitory_code === activeDormId)
        && (activeCategoryId === 'all' || r.category === activeCategoryId),
    ),
  );
  roomsCache = initialFiltered;
  if (initialFiltered.length === 0) {
    activeRoom = null;
    selectedSlot = null;
    if (emptyStateCard) {
      emptyStateCard.hidden = false;
    }
    if (roomCard) {
      roomCard.hidden = true;
    }
    if (scheduleCard) {
      scheduleCard.hidden = true;
    }
    if (matchingRoomsSection) {
      matchingRoomsSection.hidden = true;
    }
  } else {
    renderMatchingRooms(initialFiltered);
    renderSlots(currentSlots);
  }
  renderReservationsList();
  renderLiveSpotlight(campusRoomsCache);
  updateRulesTruncation();
})();
