import './bootstrap';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

document.querySelectorAll('[data-live-score-preview-url]').forEach((form) => {
    const status = document.querySelector('[data-live-score-status]');
    const answerProgress = document.querySelector('[data-live-answer-progress]');
    let timer;
    let sequence = 0;
    let controller;

    const updatePreview = async () => {
        const currentSequence = ++sequence;
        if (controller) controller.abort();
        controller = new AbortController();
        status.textContent = 'Memperbarui nilai dan persentase...';

        const payload = new FormData(form);
        payload.delete('_method');

        try {
            const response = await fetch(form.dataset.liveScorePreviewUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: payload,
                signal: controller.signal,
            });
            const result = await response.json();
            if (!response.ok) {
                const message = Object.values(result.errors || {}).flat()[0] || result.message;
                throw new Error(message || 'Isian belum dapat dihitung. Periksa kembali jawaban Anda.');
            }
            if (currentSequence !== sequence) return;

            const mode = form.dataset.liveScoreMode;
            document.querySelectorAll(`[data-live-score-mode="${mode}"][data-live-score-criterion]`).forEach((element) => {
                const metrics = result.scores[element.dataset.liveScoreCriterion];
                if (metrics && Object.prototype.hasOwnProperty.call(metrics, element.dataset.liveScoreMetric)) {
                    element.textContent = metrics[element.dataset.liveScoreMetric] || '—';
                }
            });
            status.textContent = 'Nilai dan persentase sudah diperbarui; perubahan belum tersimpan.';
        } catch (error) {
            if (error.name === 'AbortError' || currentSequence !== sequence) return;
            status.textContent = error.message || 'Gagal memperbarui nilai dan persentase.';
        }
    };

    const isAnswerField = (event) => event.target.name && event.target.name.endsWith('[answer]');
    const updateAnswerProgress = () => {
        const answered = Array.from(form.querySelectorAll('[name$="[answer]"]'))
            .filter((field) => field.type === 'radio' ? field.checked : field.value.trim() !== '').length;
        answerProgress.textContent = answerProgress.dataset.liveProgressPrefix
            + answered
            + answerProgress.dataset.liveProgressSuffix;
    };

    form.addEventListener('input', (event) => {
        if (!isAnswerField(event)) return;
        updateAnswerProgress();
        clearTimeout(timer);
        timer = setTimeout(updatePreview, 350);
    });
    form.addEventListener('change', (event) => {
        if (!isAnswerField(event)) return;
        updateAnswerProgress();
        clearTimeout(timer);
        timer = setTimeout(updatePreview, 100);
    });
});

document.querySelectorAll('[data-autosave-url]').forEach((form) => {
    const status = form.querySelector('[data-autosave-status]');
    let timer;
    let sequence = 0;
    let editVersion = 0;
    let savedVersion = 0;
    let controller;

    const saveDraft = async () => {
        window.clearTimeout(timer);
        const currentSequence = ++sequence;
        const currentEditVersion = editVersion;
        if (controller) controller.abort();
        controller = new AbortController();
        status.textContent = 'Menyimpan perubahan...';

        const payload = new FormData(form);
        payload.delete('_method');

        try {
            const response = await fetch(form.dataset.autosaveUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: payload,
                signal: controller.signal,
            });
            const result = await response.json();
            if (currentSequence !== sequence) return false;
            if (!response.ok) {
                const message = Object.values(result.errors || {}).flat()[0] || result.message;
                status.textContent = message || 'Perubahan belum dapat disimpan otomatis.';
                if (response.status === 409) {
                    form.querySelectorAll('input, textarea, select, button').forEach((field) => {
                        field.disabled = true;
                    });
                    window.setTimeout(() => {
                        window.location.assign(form.dataset.autosaveRedirectUrl);
                    }, 1200);
                }
                return false;
            }

            savedVersion = currentEditVersion;
            status.textContent = result.message || 'Perubahan tersimpan otomatis.';
            return true;
        } catch (error) {
            if (error.name === 'AbortError' || currentSequence !== sequence) return false;
            status.textContent = error.message || 'Gagal menyimpan perubahan otomatis. Gunakan tombol simpan untuk mencoba kembali.';
            return false;
        }
    };

    const hasUnsavedChanges = () => editVersion > savedVersion;
    const scheduleSave = (delay) => {
        window.clearTimeout(timer);
        timer = window.setTimeout(saveDraft, delay);
    };

    const isResponseField = (event) => event.target.name && event.target.name.startsWith('responses[');
    form.addEventListener('input', (event) => {
        if (isResponseField(event)) {
            editVersion++;
            scheduleSave(900);
        }
    });
    form.addEventListener('change', (event) => {
        if (isResponseField(event)) {
            editVersion++;
            scheduleSave(150);
        }
    });
    form.addEventListener('submit', () => {
        window.clearTimeout(timer);
        sequence++;
        if (controller) controller.abort();
    });

    document.addEventListener('click', async (event) => {
        const link = event.target.closest('a[href]');
        if (
            !link
            || !hasUnsavedChanges()
            || event.defaultPrevented
            || event.button !== 0
            || event.metaKey
            || event.ctrlKey
            || event.shiftKey
            || event.altKey
            || link.target
        ) return;

        event.preventDefault();
        const destination = link.href;
        let saved = await saveDraft();
        while (saved && hasUnsavedChanges()) {
            saved = await saveDraft();
        }
        if (saved) window.location.assign(destination);
    });
});

document.querySelectorAll('[data-datetime-picker]').forEach((picker) => {
    const form = picker.closest('form');
    const trigger = picker.querySelector('[data-datetime-picker-trigger]');
    const panel = picker.querySelector('[data-datetime-picker-panel]');
    const valueInput = picker.querySelector('[data-datetime-value]');
    const display = picker.querySelector('[data-datetime-display]');
    const monthLabel = panel.querySelector('[data-datetime-month]');
    const daysContainer = panel.querySelector('[data-datetime-days]');
    const hourSelect = panel.querySelector('[data-datetime-hour]');
    const minuteSelect = panel.querySelector('[data-datetime-minute]');
    const datePattern = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/;
    const originalValue = valueInput.value;
    const initialMatch = originalValue.match(datePattern);
    const initialDate = initialMatch
        ? new Date(Number(initialMatch[1]), Number(initialMatch[2]) - 1, Number(initialMatch[3]))
        : null;
    let selectedDate = initialDate;
    let viewDate = new Date(
        (initialDate || new Date()).getFullYear(),
        (initialDate || new Date()).getMonth(),
        1,
    );

    if (initialMatch) {
        hourSelect.value = initialMatch[4];
        minuteSelect.value = initialMatch[5];
    } else {
        hourSelect.value = '23';
        minuteSelect.value = '59';
    }

    const dateKey = (date) => [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0'),
    ].join('-');

    const updateDisplay = () => {
        const match = valueInput.value.match(datePattern);
        if (match) {
            display.textContent = `${match[3]}-${match[2]}-${match[1]} ${match[4]}:${match[5]} WIB`;
        } else if (selectedDate) {
            display.textContent = `${String(selectedDate.getDate()).padStart(2, '0')}-${String(selectedDate.getMonth() + 1).padStart(2, '0')}-${selectedDate.getFullYear()} · pilih waktu`;
        } else {
            display.textContent = 'Pilih tanggal dan waktu';
        }
    };

    const updateValue = () => {
        if (selectedDate && hourSelect.value !== '' && minuteSelect.value !== '') {
            valueInput.value = `${dateKey(selectedDate)}T${hourSelect.value}:${minuteSelect.value}`;
        } else {
            valueInput.value = '';
        }
        updateDisplay();
        renderCalendar();
    };

    const renderCalendar = () => {
        monthLabel.textContent = new Intl.DateTimeFormat('id-ID', {
            month: 'long',
            year: 'numeric',
        }).format(viewDate);
        daysContainer.replaceChildren();

        const year = viewDate.getFullYear();
        const month = viewDate.getMonth();
        const firstWeekday = (new Date(year, month, 1).getDay() + 6) % 7;
        const daysInMonth = new Date(year, month + 1, 0).getDate();
        const todayKey = dateKey(new Date());
        const selectedKey = selectedDate ? dateKey(selectedDate) : null;
        const calendarCellCount = Math.ceil((firstWeekday + daysInMonth) / 7) * 7;

        for (let index = 0; index < calendarCellCount; index++) {
            const day = index - firstWeekday + 1;
            if (day < 1 || day > daysInMonth) {
                const emptyDay = document.createElement('span');
                emptyDay.className = 'h-7';
                daysContainer.append(emptyDay);
                continue;
            }

            const date = new Date(year, month, day);
            const key = dateKey(date);
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = String(day);
            button.setAttribute('aria-label', new Intl.DateTimeFormat('id-ID', {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            }).format(date));
            button.setAttribute('aria-pressed', String(key === selectedKey));
            button.className = key === selectedKey
                ? 'h-7 rounded-md bg-indigo-700 text-xs font-semibold text-white'
                : `h-7 rounded-md text-xs font-medium hover:bg-indigo-50 ${key === todayKey ? 'ring-1 ring-indigo-300' : ''}`;
            button.addEventListener('click', () => {
                selectedDate = date;
                updateValue();
            });
            daysContainer.append(button);
        }
    };

    const positionPanel = () => {
        if (panel.classList.contains('hidden')) return;
        const bounds = trigger.getBoundingClientRect();
        const panelBounds = panel.getBoundingClientRect();
        const panelWidth = panelBounds.width;
        const card = trigger.closest('form') || picker;
        const cardBounds = card.getBoundingClientRect();
        const sideGap = 12;
        const rightSide = cardBounds.right + sideGap;
        const hasRoomOnRight = rightSide + panelWidth <= window.innerWidth - 8;

        if (hasRoomOnRight) {
            panel.style.left = `${rightSide + window.scrollX}px`;
            panel.style.maxHeight = `${Math.max(220, Math.min(cardBounds.height, window.innerHeight - cardBounds.top - 8))}px`;
            panel.style.top = `${cardBounds.top + window.scrollY}px`;
            return;
        }

        const left = Math.max(8, Math.min(bounds.left, window.innerWidth - panelWidth - 8));
        panel.style.left = `${left + window.scrollX}px`;
        panel.style.top = `${bounds.bottom + 8 + window.scrollY}px`;
        panel.style.maxHeight = `${Math.max(180, window.innerHeight - bounds.bottom - 16)}px`;
    };

    const closePanel = () => {
        panel.classList.add('hidden');
        trigger.setAttribute('aria-expanded', 'false');
    };

    const restoreOriginalValue = () => {
        const match = originalValue.match(datePattern);
        selectedDate = match
            ? new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]))
            : null;
        viewDate = new Date(
            (selectedDate || new Date()).getFullYear(),
            (selectedDate || new Date()).getMonth(),
            1,
        );
        hourSelect.value = match ? match[4] : '23';
        minuteSelect.value = match ? match[5] : '59';
        valueInput.value = originalValue;
        updateDisplay();
        renderCalendar();
    };

    if (form) form.addEventListener('reset', () => window.setTimeout(restoreOriginalValue, 0));

    const openPanel = () => {
        document.querySelectorAll('[data-datetime-picker-panel]').forEach((otherPanel) => {
            if (otherPanel !== panel) otherPanel.classList.add('hidden');
        });
        if (!selectedDate) {
            viewDate = new Date(new Date().getFullYear(), new Date().getMonth(), 1);
        } else {
            viewDate = new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1);
        }
        renderCalendar();
        document.body.append(panel);
        panel.classList.remove('hidden');
        trigger.setAttribute('aria-expanded', 'true');
        positionPanel();
    };

    trigger.addEventListener('click', () => {
        if (panel.classList.contains('hidden')) {
            openPanel();
        } else {
            closePanel();
        }
    });
    panel.querySelector('[data-datetime-prev]').addEventListener('click', () => {
        viewDate = new Date(viewDate.getFullYear(), viewDate.getMonth() - 1, 1);
        renderCalendar();
    });
    panel.querySelector('[data-datetime-next]').addEventListener('click', () => {
        viewDate = new Date(viewDate.getFullYear(), viewDate.getMonth() + 1, 1);
        renderCalendar();
    });
    hourSelect.addEventListener('change', updateValue);
    minuteSelect.addEventListener('change', updateValue);
    panel.querySelector('[data-datetime-clear]').addEventListener('click', () => {
        selectedDate = null;
        hourSelect.value = '23';
        minuteSelect.value = '59';
        valueInput.value = '';
        updateDisplay();
        renderCalendar();
    });
    panel.querySelector('[data-datetime-close]').addEventListener('click', closePanel);

    document.addEventListener('click', (event) => {
        if (!picker.contains(event.target) && !panel.contains(event.target)) closePanel();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.classList.contains('hidden')) {
            closePanel();
            trigger.focus();
        }
    });
    window.addEventListener('resize', positionPanel);

    renderCalendar();
    updateDisplay();
});

document.querySelectorAll('[data-cancel-assignment-edit]').forEach((button) => {
    button.addEventListener('click', () => {
        const form = button.closest('form');
        const details = button.closest('details');
        if (!form || !details) return;

        form.reset();
        form.querySelectorAll('[data-datetime-picker-trigger]').forEach((trigger) => {
            const panel = document.getElementById(trigger.getAttribute('aria-controls'));
            if (panel) panel.classList.add('hidden');
            trigger.setAttribute('aria-expanded', 'false');
        });
        details.open = false;
    });
});
