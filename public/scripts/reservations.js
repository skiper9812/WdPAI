(() => {
  const root = document.getElementById('main-content');
  if (!root) {
    return;
  }

  let catalog = [];
  let i18n = {};
  try {
    catalog = JSON.parse(root.dataset.rooms || '[]');
    i18n = JSON.parse(root.dataset.i18n || '{}');
  } catch {
    return;
  }

  if (!Array.isArray(catalog) || catalog.length === 0) {
    return;
  }

  const dormButtons = Array.from(document.querySelectorAll('[data-dorm-filter]'));
  const categoryButtons = Array.from(document.querySelectorAll('[data-category-filter]'));
  const dayTabs = Array.from(document.querySelectorAll('[data-day-id]'));
  const nextDayButton = document.getElementById('res-day-next');
  const slotButtons = Array.from(document.querySelectorAll('.res-slot-card'));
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

  const summaryDorm = document.getElementById('res-summary-dorm');
  const summaryRoom = document.getElementById('res-summary-room');
  const summarySlot = document.getElementById('res-summary-slot');
  const summaryDuration = document.getElementById('res-summary-duration');

  const confirmForm = document.getElementById('res-confirm-form');
  const coResidentInput = document.getElementById('co-resident-input');
  const termsCheckbox = document.getElementById('terms-accept');
  const feedbackBox = document.getElementById('res-feedback');
  const clearButton = document.getElementById('res-clear-btn');

  let activeDormId = 'ds4';
  let activeCategoryId = 'tabletennis';
  let activeRoom = catalog[0];
  let activeDayIndex = 0;
  let selectedSlotId = '16:00-18:00';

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

  const renderRoom = (room) => {
    activeRoom = room;
    if (roomImage) {
      roomImage.src = room.image;
      roomImage.alt = room.title;
    }
    if (roomNumber) {
      roomNumber.textContent = `Sala ${room.number}`;
    }
    if (roomFloor) {
      roomFloor.textContent = room.floor;
    }
    if (roomDormTag) {
      roomDormTag.textContent = room.dormName.toUpperCase();
    }
    if (roomHours) {
      roomHours.textContent = room.hours;
    }
    if (roomTitle) {
      roomTitle.textContent = room.title;
    }
    if (roomDesc) {
      roomDesc.textContent = room.description;
    }
    if (roomCapacity) {
      roomCapacity.textContent = (i18n.capacityTpl || 'Capacity: max :max').replace(':max', String(room.capacity));
    }
    if (summaryDorm) {
      summaryDorm.textContent = room.dormName;
    }
    if (summaryRoom) {
      summaryRoom.textContent = room.shortTitle;
    }
  };

  const updateSlotSummary = () => {
    const activeDayTab = dayTabs[activeDayIndex];
    const dayLabel = activeDayTab ? (activeDayTab.dataset.dayLabel || activeDayTab.textContent.trim()) : '';

    if (!selectedSlotId) {
      if (summarySlot) {
        summarySlot.textContent = i18n.slotNone || '—';
      }
      if (summaryDuration) {
        summaryDuration.textContent = i18n.durationNone || '—';
      }
      return;
    }

    const activeSlotBtn = slotButtons.find((btn) => btn.dataset.slotId === selectedSlotId);
    const slotTime = activeSlotBtn ? (activeSlotBtn.dataset.slotTime || selectedSlotId) : selectedSlotId;

    if (summarySlot) {
      summarySlot.textContent = dayLabel ? `${dayLabel} • ${slotTime}` : slotTime;
    }
    if (summaryDuration) {
      summaryDuration.textContent = i18n.durationValue || '2h';
    }
  };

  const applySlotVisualState = (btn, state) => {
    btn.classList.remove(
      'res-slot-card--available',
      'res-slot-card--selected',
      'res-slot-card--occupied',
      'res-slot-card--maintenance',
    );
    btn.classList.add(`res-slot-card--${state}`);
    btn.setAttribute('aria-pressed', state === 'selected' ? 'true' : 'false');

    const iconWrap = btn.querySelector('.res-slot-state-icon');
    const badge = btn.querySelector('.res-slot-badge');
    const sub = btn.querySelector('.res-slot-sub');

    if (iconWrap) {
      const iconSpan = document.createElement('span');
      if (state === 'selected') {
        iconSpan.className = 'ikona-mask ikona-check';
      } else if (state === 'occupied') {
        iconSpan.className = 'ikona-mask ikona-lock';
      } else if (state === 'maintenance') {
        iconSpan.className = 'ikona-mask ikona-broom';
      } else {
        iconSpan.className = 'ikona-mask ikona-plus';
      }
      iconWrap.replaceChildren(iconSpan);
    }

    if (badge) {
      if (state === 'selected') {
        badge.textContent = i18n.slotSelectedBadge || 'SELECTED';
      } else if (state === 'occupied') {
        badge.textContent = i18n.slotOccupied || 'Booked';
      } else if (state === 'maintenance') {
        badge.textContent = i18n.slotMaintenance || 'Maintenance';
      } else {
        badge.textContent = i18n.slotAvailable || 'Available';
      }
    }

    if (sub) {
      if (state === 'selected') {
        sub.textContent = i18n.slotSelectedDesc || '';
      } else if (state === 'available') {
        const defaultState = btn.dataset.slotDefaultState;
        sub.textContent = defaultState === 'available'
          ? (btn.dataset.slotDefaultSub || i18n.slotClickToSelect || '')
          : (i18n.slotClickToSelect || '');
      }
    }
  };

  const selectSlot = (slotId) => {
    selectedSlotId = slotId;
    slotButtons.forEach((btn) => {
      if (btn.disabled) {
        return;
      }
      const isTarget = btn.dataset.slotId === slotId;
      applySlotVisualState(btn, isTarget ? 'selected' : 'available');
    });
    updateSlotSummary();
    clearFeedback();
  };

  const getRoomStatus = (room) => room.availabilityStatus || 'available';

  const sortRoomsByAvailability = (rooms) => {
    const rank = { available: 0, full: 1, maintenance: 2 };
    return [...rooms].sort((a, b) => (rank[getRoomStatus(a)] ?? 0) - (rank[getRoomStatus(b)] ?? 0));
  };

  const filterRooms = (dormId, categoryId) => sortRoomsByAvailability(
    catalog.filter(
      (r) => (dormId === 'all' || r.dormId === dormId) && (categoryId === 'all' || r.category === categoryId),
    ),
  );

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
      dormSpan.textContent = room.dormName;

      const numSpan = document.createElement('span');
      numSpan.className = 'res-room-option-num';
      numSpan.textContent = `Sala ${room.number}`;

      top.append(dormSpan, numSpan);

      const titleSpan = document.createElement('span');
      titleSpan.className = 'res-room-option-title';
      titleSpan.textContent = room.title;

      option.append(top, titleSpan);

      if (isUnavailable) {
        option.title = status === 'maintenance'
          ? (i18n.roomStatusMaintenance || 'Out of service')
          : (i18n.roomStatusFull || 'Fully booked');
      } else {
        option.addEventListener('click', () => {
          renderRoom(room);
          renderMatchingRooms(matches);
          clearFeedback();
        });
      }

      fragment.appendChild(option);
    });

    matchingRoomsGrid.replaceChildren(fragment);
  };

  const applyFilters = () => {
    const matches = filterRooms(activeDormId, activeCategoryId);
    const availableMatches = matches.filter((r) => getRoomStatus(r) === 'available');

    if (matches.length === 0 || availableMatches.length === 0) {
      activeRoom = null;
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
        if (matches.length > 1) {
          renderMatchingRooms(matches);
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
      if (summarySlot) {
        summarySlot.textContent = i18n.slotNone || '—';
      }
      if (summaryDuration) {
        summaryDuration.textContent = i18n.durationNone || '—';
      }
      clearFeedback();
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

    const keepCurrent = activeRoom && availableMatches.some((r) => r.id === activeRoom.id);
    const nextRoom = keepCurrent ? activeRoom : availableMatches[0];
    renderRoom(nextRoom);
    renderMatchingRooms(matches);
    updateSlotSummary();
    clearFeedback();
  };

  dormButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      activeDormId = btn.dataset.dormFilter || 'all';
      setActiveButton(dormButtons, 'data-dorm-filter', activeDormId, 'aria-pressed');
      applyFilters();
    });
  });

  categoryButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      activeCategoryId = btn.dataset.categoryFilter || 'all';
      setActiveButton(categoryButtons, 'data-category-filter', activeCategoryId, 'aria-pressed');
      applyFilters();
    });
  });

  if (resetFiltersButton) {
    resetFiltersButton.addEventListener('click', () => {
      activeCategoryId = 'all';
      setActiveButton(categoryButtons, 'data-category-filter', 'all', 'aria-pressed');
      applyFilters();
    });
  }

  dayTabs.forEach((tab, index) => {
    tab.addEventListener('click', () => {
      activeDayIndex = index;
      setActiveButton(dayTabs, 'data-day-id', tab.dataset.dayId || '', 'aria-selected');
      updateSlotSummary();
      clearFeedback();
    });
  });

  if (nextDayButton && dayTabs.length > 0) {
    nextDayButton.addEventListener('click', () => {
      activeDayIndex = (activeDayIndex + 1) % dayTabs.length;
      const nextTab = dayTabs[activeDayIndex];
      setActiveButton(dayTabs, 'data-day-id', nextTab.dataset.dayId || '', 'aria-selected');
      updateSlotSummary();
      clearFeedback();
    });
  }

  slotButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      if (btn.disabled) {
        return;
      }
      const id = btn.dataset.slotId || '';
      if (id === selectedSlotId) {
        selectSlot('');
      } else {
        selectSlot(id);
      }
    });
  });

  jumpButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      const targetRoomId = btn.dataset.jumpRoom || '';
      const targetRoom = catalog.find((r) => r.id === targetRoomId);
      if (!targetRoom) {
        return;
      }
      activeDormId = targetRoom.dormId;
      activeCategoryId = targetRoom.category;
      setActiveButton(dormButtons, 'data-dorm-filter', activeDormId, 'aria-pressed');
      setActiveButton(categoryButtons, 'data-category-filter', activeCategoryId, 'aria-pressed');
      activeRoom = targetRoom;
      applyFilters();
      if (roomCard) {
        roomCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    });
  });

  if (clearButton) {
    clearButton.addEventListener('click', () => {
      selectSlot('');
      if (coResidentInput) {
        coResidentInput.value = '';
      }
      showFeedback('info', i18n.mockCleared || 'Selection cleared.');
    });
  }

  if (confirmForm) {
    confirmForm.addEventListener('submit', (event) => {
      event.preventDefault();

      if (!activeRoom || !selectedSlotId) {
        showFeedback('error', i18n.errSelectSlot || 'Please select a slot.');
        return;
      }

      if (termsCheckbox && !termsCheckbox.checked) {
        showFeedback('error', i18n.errAcceptTerms || 'Please accept regulations.');
        termsCheckbox.focus();
        return;
      }

      const activeDayTab = dayTabs[activeDayIndex];
      const dayLabel = activeDayTab ? (activeDayTab.dataset.dayLabel || activeDayTab.textContent.trim()) : '';
      const activeSlotBtn = slotButtons.find((btn) => btn.dataset.slotId === selectedSlotId);
      const slotTime = activeSlotBtn ? (activeSlotBtn.dataset.slotTime || selectedSlotId) : selectedSlotId;
      const slotLabel = dayLabel ? `${dayLabel} • ${slotTime}` : slotTime;

      const msg = (i18n.mockSubmitted || 'Preview: :slot')
        .replace(':slot', slotLabel)
        .replace(':room', activeRoom.title)
        .replace(':dorm', activeRoom.dormName);

      if (activeSlotBtn) {
        const sub = activeSlotBtn.querySelector('.res-slot-sub');
        if (sub) {
          sub.textContent = i18n.slotBookedMockDesc || 'Booked (preview)';
        }
      }

      showFeedback('success', msg);
    });
  }

  updateSlotSummary();
})();
