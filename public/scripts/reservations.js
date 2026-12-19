(() => {
  const root = document.getElementById('main-content');
  if (!root) {
    return;
  }

  let initialRooms = [];
  let initialDetails = null;
  let initialMyReservations = [];
  let i18n = {};
  try {
    initialRooms = JSON.parse(root.dataset.rooms || '[]');
    initialDetails = JSON.parse(root.dataset.initialDetails || 'null');
    initialMyReservations = JSON.parse(root.dataset.myReservations || '[]');
    i18n = JSON.parse(root.dataset.i18n || '{}');
  } catch {
    return;
  }

  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrfToken = csrfMeta ? (csrfMeta.getAttribute('content') || '') : '';

  const dormButtons = Array.from(document.querySelectorAll('[data-dorm-filter]'));
  const categoryButtons = Array.from(document.querySelectorAll('[data-category-filter]'));
  const dayTabs = Array.from(document.querySelectorAll('[data-day-id]'));
  const nextDayButton = document.getElementById('res-day-next');
  const slotsGrid = document.getElementById('res-slots-grid');
  const jumpButtons = Array.from(document.querySelectorAll('[data-jump-room]'));

  const roomImage = document.getElementById('res-room-image');
  const roomNumber = document.getElementById('res-room-number');
  const roomFloor = document.getElementById('res-room-floor');
  const roomDormTag = document.getElementById('res-room-dorm-tag');
  const roomHours = document.getElementById('res-room-hours');
  const roomTitle = document.getElementById('res-room-title');
  const roomDesc = document.getElementById('res-room-desc');
  const roomCapacity = document.getElementById('res-room-capacity');
  const roomCard = document.getElementById('res-room-card');
  const scheduleCard = document.getElementById('res-schedule-card');
  const matchingRoomsSection = document.getElementById('res-matching-rooms');
  const matchingRoomsHeading = document.getElementById('res-matching-rooms-heading');
  const matchingRoomsGrid = document.getElementById('res-matching-rooms-grid');
  const emptyStateCard = document.getElementById('res-empty-state');
  const resetFiltersButton = document.getElementById('res-reset-filters-btn');
  const myReservationsList = document.getElementById('res-my-reservations-list');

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

  let activeDormId = root.dataset.defaultDorm || 'all';
  let activeCategoryId = root.dataset.defaultCategory || 'all';
  let activeDate = root.dataset.activeDate || '';
  let activeDayIndex = 0;
  let roomsCache = Array.isArray(initialRooms) ? initialRooms : [];
  let activeRoom = initialDetails && initialDetails.room ? initialDetails.room : (roomsCache[0] || null);
  let currentSlots = initialDetails && Array.isArray(initialDetails.slots) ? initialDetails.slots : [];
  let selectedSlot = null;
  let myReservations = Array.isArray(initialMyReservations) ? initialMyReservations : [];

  const getRoomStatus = (room) => room.availability || room.availability_status || 'available';

  const sortRoomsByAvailability = (rooms) => {
    const rank = { available: 0, full: 1, maintenance: 2 };
    return [...rooms].sort((a, b) => (rank[getRoomStatus(a)] ?? 0) - (rank[getRoomStatus(b)] ?? 0));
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
    const datePart = startDate.toLocaleDateString(undefined, { day: '2-digit', month: '2-digit', year: 'numeric' });
    const startPart = startDate.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
    const endPart = endDate.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
    return `${datePart} • ${startPart} – ${endPart}`;
  };

  const renderRoom = (room) => {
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

  const renderSlots = (slots) => {
    currentSlots = Array.isArray(slots) ? slots : [];
    if (!slotsGrid) {
      return;
    }

    const stillAvailable = selectedSlot
      ? currentSlots.find((s) => s.starts_at === selectedSlot.starts_at && s.status === 'available')
      : null;

    if (!stillAvailable) {
      selectedSlot = currentSlots.find((s) => s.status === 'available') || null;
    } else {
      selectedSlot = stillAvailable;
    }

    const fragment = document.createDocumentFragment();

    currentSlots.forEach((slot) => {
      const rawStatus = slot.status || 'available';
      const isSelected = Boolean(selectedSlot && selectedSlot.starts_at === slot.starts_at && rawStatus === 'available');
      let uiState = 'available';
      if (rawStatus === 'booked') {
        uiState = 'occupied';
      } else if (rawStatus === 'maintenance' || rawStatus === 'past') {
        uiState = 'maintenance';
      } else if (isSelected) {
        uiState = 'selected';
      }

      const isDisabled = uiState === 'occupied' || uiState === 'maintenance';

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
      const isSelected = !isUnavailable && activeRoom && activeRoom.id === room.id;

      const option = document.createElement('button');
      option.type = 'button';
      option.className = `res-room-option res-room-option--${status}${isSelected ? ' is-selected' : ''}`;
      option.setAttribute('aria-pressed', isSelected ? 'true' : 'false');

      if (isUnavailable) {
        option.disabled = true;
        option.setAttribute('aria-disabled', 'true');
      }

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
      } else {
        option.addEventListener('click', () => {
          loadRoomDetails(room.id, activeDate).catch((err) => showFeedback('error', err.message));
          clearFeedback();
        });
      }

      fragment.appendChild(option);
    });

    matchingRoomsGrid.replaceChildren(fragment);
  };

  const renderMyReservations = (items) => {
    myReservations = Array.isArray(items) ? items : [];
    if (!myReservationsList) {
      return;
    }

    if (myReservations.length === 0) {
      const emptyP = document.createElement('p');
      emptyP.className = 'res-my-empty';
      emptyP.textContent = i18n.mySectionEmpty || 'No active reservations.';
      myReservationsList.replaceChildren(emptyP);
      return;
    }

    const fragment = document.createDocumentFragment();
    myReservations.forEach((item) => {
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
      cancelBtn.addEventListener('click', async () => {
        cancelBtn.disabled = true;
        try {
          await apiFetch(`/api/reservations/${item.id}`, { method: 'DELETE' });
          showFeedback('success', i18n.cancelSuccess || 'Reservation cancelled.');
          await refreshMyReservations();
          if (activeRoom && activeRoom.id === item.room_id) {
            await loadRoomDetails(activeRoom.id, activeDate);
          }
        } catch (err) {
          cancelBtn.disabled = false;
          showFeedback('error', err.message || i18n.errorNetwork || 'Error');
        }
      });

      footer.append(pinSpan, cancelBtn);
      card.append(header, meta, footer);
      fragment.appendChild(card);
    });

    myReservationsList.replaceChildren(fragment);
  };

  const refreshMyReservations = async () => {
    const res = await apiFetch('/api/reservations?scope=mine');
    renderMyReservations(res.data || []);
  };

  const loadRoomDetails = async (roomId, date) => {
    const res = await apiFetch(`/api/rooms/${roomId}?date=${encodeURIComponent(date)}`);
    if (!res.data || !res.data.room) {
      return;
    }
    renderRoom(res.data.room);
    renderSlots(res.data.slots || []);
    const sorted = sortRoomsByAvailability(roomsCache);
    renderMatchingRooms(sorted);
  };

  const applyRoomsCatalog = async (rooms, preferredRoomId = null) => {
    roomsCache = Array.isArray(rooms) ? rooms : [];
    const sorted = sortRoomsByAvailability(roomsCache);
    const availableMatches = sorted.filter((r) => getRoomStatus(r) === 'available');

    if (sorted.length === 0 || availableMatches.length === 0) {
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
        if (sorted.length > 1) {
          renderMatchingRooms(sorted);
        } else {
          matchingRoomsSection.hidden = true;
        }
      }
      if (summaryDorm) {
        summaryDorm.textContent = '—';
      }
      if (summaryRoom) {
        summaryRoom.textContent = '—';
      }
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
      nextRoom = availableMatches.find((r) => r.id === preferredRoomId) || null;
    }
    if (!nextRoom && activeRoom) {
      nextRoom = availableMatches.find((r) => r.id === activeRoom.id) || null;
    }
    if (!nextRoom) {
      nextRoom = availableMatches[0];
    }

    await loadRoomDetails(nextRoom.id, activeDate);
  };

  const fetchFilteredRooms = async (preferredRoomId = null) => {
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

    const res = await apiFetch(`/api/rooms?${params.toString()}`);
    await applyRoomsCatalog(res.data || [], preferredRoomId);
  };

  dormButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      activeDormId = btn.dataset.dormFilter || 'all';
      setActiveButton(dormButtons, 'data-dorm-filter', activeDormId, 'aria-pressed');
      clearFeedback();
      fetchFilteredRooms().catch((err) => showFeedback('error', err.message));
    });
  });

  categoryButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      activeCategoryId = btn.dataset.categoryFilter || 'all';
      setActiveButton(categoryButtons, 'data-category-filter', activeCategoryId, 'aria-pressed');
      clearFeedback();
      fetchFilteredRooms().catch((err) => showFeedback('error', err.message));
    });
  });

  if (resetFiltersButton) {
    resetFiltersButton.addEventListener('click', () => {
      activeCategoryId = 'all';
      setActiveButton(categoryButtons, 'data-category-filter', 'all', 'aria-pressed');
      clearFeedback();
      fetchFilteredRooms().catch((err) => showFeedback('error', err.message));
    });
  }

  dayTabs.forEach((tab, index) => {
    tab.addEventListener('click', () => {
      activeDayIndex = index;
      activeDate = tab.dataset.dayDate || activeDate;
      setActiveButton(dayTabs, 'data-day-id', tab.dataset.dayId || '', 'aria-selected');
      clearFeedback();
      fetchFilteredRooms(activeRoom ? activeRoom.id : null).catch((err) => showFeedback('error', err.message));
    });
  });

  if (nextDayButton && dayTabs.length > 0) {
    nextDayButton.addEventListener('click', () => {
      activeDayIndex = (activeDayIndex + 1) % dayTabs.length;
      const nextTab = dayTabs[activeDayIndex];
      activeDate = nextTab.dataset.dayDate || activeDate;
      setActiveButton(dayTabs, 'data-day-id', nextTab.dataset.dayId || '', 'aria-selected');
      clearFeedback();
      fetchFilteredRooms(activeRoom ? activeRoom.id : null).catch((err) => showFeedback('error', err.message));
    });
  }

  jumpButtons.forEach((btn) => {
    btn.addEventListener('click', async () => {
      const targetCode = btn.dataset.jumpRoom || '';
      if (!targetCode) {
        return;
      }
      try {
        const res = await apiFetch(`/api/rooms?date=${encodeURIComponent(activeDate)}`);
        const allRooms = Array.isArray(res.data) ? res.data : [];
        const target = allRooms.find((r) => r.code === targetCode);
        if (!target) {
          return;
        }
        activeDormId = target.dormitory_code;
        activeCategoryId = target.category;
        setActiveButton(dormButtons, 'data-dorm-filter', activeDormId, 'aria-pressed');
        setActiveButton(categoryButtons, 'data-category-filter', activeCategoryId, 'aria-pressed');
        await fetchFilteredRooms(target.id);
        if (roomCard) {
          roomCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      } catch (err) {
        showFeedback('error', err.message);
      }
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
        await loadRoomDetails(activeRoom.id, activeDate);
        await refreshMyReservations();
        showFeedback('success', msg);
      } catch (err) {
        showFeedback('error', err.message || i18n.errorNetwork || 'Booking failed.');
        if (err.status === 409 && activeRoom) {
          loadRoomDetails(activeRoom.id, activeDate).catch(() => {});
        }
      } finally {
        if (submitButton) {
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
  renderMatchingRooms(initialFiltered);
  renderSlots(currentSlots);
  renderMyReservations(myReservations);
})();
