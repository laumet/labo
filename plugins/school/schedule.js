(function () {
	const days = ['mon', 'tue', 'wed', 'thu', 'fri'];
	const blockTypes = ['before_school', 'lesson', 'short_break', 'long_break', 'midday_break', 'meal_break', 'after_school'];
	const text = key => {
		const translationKey = key.startsWith('school.schedule.') ? key : `school.schedule.${key}`;
		return typeof labT === 'function' ? labT(translationKey) : translationKey;
	};

	function status(root, value) {
		const element = root.querySelector('[data-schedule-status]');
		if (element) { element.textContent = value ? text(value) : ''; }
	}

	function request(root, job, values, callback) {
		const form = new FormData();
		form.append('to_do', 'plugin_job');
		form.append('plugin', 'school');
		form.append('plugin_job', job);
		Object.entries(values).forEach(([key, value]) => form.append(key, String(value)));
		ajaxPost(labSwapUrl, form, response => {
			if (response === 'ko-not_logged') { window.location.href = ''; return; }
			if (response.substr(0, 3) !== 'ok-') {
				status(root, response.substr(0, 3) === 'ko-' ? response.substr(3) : 'school.schedule.error.generic');
				return;
			}
			try {
				callback(JSON.parse(response.substr(3)));
			} catch (error) {
				status(root, 'school.schedule.error.generic');
			}
		});
	}

	function button(label, className) {
		const element = document.createElement('button');
		element.type = 'button';
		element.textContent = label;
		if (className) { element.className = className; }
		return element;
	}

	function boardHeader(container) {
		const timeHeading = document.createElement('div');
		timeHeading.className = 'school-schedule-grid-heading';
		timeHeading.textContent = text('time');
		container.appendChild(timeHeading);
		days.forEach(day => {
			const heading = document.createElement('div');
			heading.className = 'school-schedule-grid-heading';
			heading.textContent = text(`day.${day}`);
			container.appendChild(heading);
		});
	}

	function resetTeacher(root) {
		const studentSelect = root.querySelector('[data-schedule-student]');
		const placeholder = document.createElement('option');
		placeholder.value = '';
		placeholder.textContent = text('choose_student');
		studentSelect.replaceChildren(placeholder);
		studentSelect.disabled = true;
		const week = root.querySelector('[data-schedule-week]');
		week.replaceChildren();
		week.classList.add('school-schedule-board');
		boardHeader(week);
	}

	function addBoardTimeCell(container, period, index) {
		const cell = document.createElement('div');
		cell.className = 'school-schedule-grid-time';
		cell.textContent = period
			? `${period.start_time}–${period.end_time}`
			: `${text('block')} ${index + 1}`;
		container.appendChild(cell);
	}

	function adminPeriodCell(root, period = null, templateSlot = null) {
		const cell = document.createElement('div');
		cell.className = `school-schedule-grid-cell school-schedule-editor${period ? ` is-${period.block_type}` : ''}`;
		cell.dataset.schedulePeriod = '';
		cell.dataset.periodId = period ? String(period.id) : '';
		cell.dataset.templateSlot = period ? String(period.template_slot) : String(templateSlot);

		const type = document.createElement('select');
		type.dataset.periodType = '';
		type.setAttribute('aria-label', text('block_type'));
		blockTypes.forEach(blockType => {
			const option = document.createElement('option');
			option.value = blockType;
			option.textContent = text(`block.${blockType}`);
			type.appendChild(option);
		});
		type.value = period ? period.block_type : 'lesson';
		type.disabled = rootIsReadOnly(root);
		cell.appendChild(type);

		const times = document.createElement('div');
		times.className = 'school-schedule-time-inputs';
		['start_time', 'end_time'].forEach((name, index) => {
			const input = document.createElement('input');
			input.type = 'time';
			input.required = true;
			input.setAttribute('aria-label', text(index === 0 ? 'start' : 'end'));
			input.dataset.periodTime = name;
			input.value = period ? period[name] : '';
			input.disabled = rootIsReadOnly(root);
			times.appendChild(input);
		});
		cell.appendChild(times);

		const actions = document.createElement('div');
		actions.className = 'school-schedule-cell-actions';
		const save = button(text('save'));
		save.dataset.scheduleSave = '';
		save.disabled = rootIsReadOnly(root);
		actions.appendChild(save);
		if (period) {
			const remove = button(text('delete'));
			remove.dataset.scheduleDelete = '';
			remove.disabled = rootIsReadOnly(root) || root.dataset.scheduleDeletable === '0';
			actions.appendChild(remove);
		} else {
			const cancel = button(text('cancel'));
			cancel.dataset.scheduleCancel = '';
			actions.appendChild(cancel);
		}
		cell.appendChild(actions);
		return cell;
	}

	function renderAdmin(root, periods, nextTemplateSlot) {
		const container = root.querySelector('[data-schedule-template]');
		container.replaceChildren();
		container.classList.add('school-schedule-template');
		root.dataset.nextTemplateSlot = String(nextTemplateSlot || (periods.length ? Math.max(...periods.map(period => Number(period.template_slot))) + 1 : 1));
		const timeHeading = document.createElement('div');
		timeHeading.className = 'school-schedule-grid-heading';
		timeHeading.textContent = text('time');
		container.appendChild(timeHeading);
		const blockHeading = document.createElement('div');
		blockHeading.className = 'school-schedule-grid-heading';
		blockHeading.textContent = text('daily_blocks');
		container.appendChild(blockHeading);
		periods.sort((a, b) => a.start_time.localeCompare(b.start_time)).forEach(period => {
			addBoardTimeCell(container, period, Number(period.template_slot) - 1);
			container.appendChild(adminPeriodCell(root, period));
		});
		const timeCell = document.createElement('div');
		timeCell.className = 'school-schedule-grid-time';
		container.appendChild(timeCell);
		const addCell = document.createElement('div');
		addCell.className = 'school-schedule-grid-cell school-schedule-add-cell';
		const add = button(text('add_period'));
		add.dataset.scheduleAdd = '';
		add.disabled = rootIsReadOnly(root);
		addCell.appendChild(add);
		container.appendChild(addCell);
	}

	function rootIsReadOnly(root) {
		return root.dataset.scheduleEditable === '0';
	}

	function loadAdmin(root, successMessage = '') {
		const siteId = root.querySelector('[data-schedule-site]').value;
		request(root, 'schedule_admin_get', { site_id: siteId }, data => {
			renderAdmin(root, data.periods || [], data.next_template_slot);
			status(root, successMessage);
		});
	}

	function loadTeacher(root, requestedStudent = null, successMessage = '') {
		const siteId = root.querySelector('[data-schedule-site]').value;
		if (!siteId) {
			resetTeacher(root);
			status(root, '');
			return;
		}
		const studentSelect = root.querySelector('[data-schedule-student]');
		const studentId = requestedStudent === null ? studentSelect.value : requestedStudent;
		request(root, 'schedule_teacher_get', { site_id: siteId, child_id: studentId || '' }, data => {
			if (root.querySelector('[data-schedule-site]').value !== siteId) { return; }
			const previous = studentId && (data.students || []).some(student => String(student.id) === String(studentId))
				? String(studentId) : '';
			studentSelect.replaceChildren();
			const placeholder = document.createElement('option');
			placeholder.value = '';
			placeholder.textContent = text('choose_student');
			studentSelect.appendChild(placeholder);
			(data.students || []).forEach(student => {
				const option = document.createElement('option');
				option.value = String(student.id);
				option.textContent = student.label;
				studentSelect.appendChild(option);
			});
			studentSelect.disabled = (data.students || []).length === 0;
			studentSelect.value = previous;
			renderWeek(root, data.periods || [], data.selected || [], previous !== '');
			status(root, successMessage);
		});
	}

	function renderWeek(root, periods, selected, hasStudent) {
		const week = root.querySelector('[data-schedule-week]');
		week.replaceChildren();
		week.classList.add('school-schedule-board');
		boardHeader(week);
		if (!hasStudent) { return; }
		const byDay = days.map((_, offset) => periods
			.filter(period => Number(period.weekday) === offset + 1)
			.sort((a, b) => a.start_time.localeCompare(b.start_time)));
		const rowCount = Math.max(0, ...byDay.map(day => day.length));
		for (let index = 0; index < rowCount; index++) {
			const first = byDay.find(day => day[index]);
			addBoardTimeCell(week, first ? first[index] : null, index);
			byDay.forEach(day => {
				const cell = document.createElement('div');
				cell.className = 'school-schedule-grid-cell';
				const period = day[index];
				if (period) {
					if (period.block_type === 'lesson') {
						cell.classList.add('school-schedule-lesson-block');
						const present = selected.includes(Number(period.id));
						const slot = button(`${text('block.lesson')} · ${text(present ? 'at_school' : 'not_at_school')}`, 'school-schedule-attendance');
						slot.dataset.scheduleAttendance = '';
						slot.dataset.periodId = String(period.id);
						slot.dataset.present = present ? '1' : '0';
						slot.setAttribute('aria-pressed', String(present));
						slot.disabled = !hasStudent || rootIsReadOnly(root);
						cell.appendChild(slot);
					} else {
						cell.classList.add('school-schedule-readonly-block', `is-${period.block_type}`);
						const label = document.createElement('span');
						label.textContent = text(`block.${period.block_type}`);
						cell.appendChild(label);
					}
					const time = document.createElement('small');
					time.textContent = `${period.start_time}–${period.end_time}`;
					cell.appendChild(time);
				}
				week.appendChild(cell);
			});
		}
		if (rowCount === 0) {
			const empty = document.createElement('p');
			empty.className = 'school-schedule-empty';
			empty.textContent = text('no_periods');
			week.appendChild(empty);
		}
	}

	function init(root) {
		if (root.dataset.scheduleReady || !root.querySelector('[data-schedule-site]')) { return; }
		root.dataset.scheduleReady = '1';
		if (root.dataset.schoolSchedule === 'admin') {
			loadAdmin(root);
		} else if (root.querySelector('[data-schedule-site]').value) {
			loadTeacher(root);
		} else {
			resetTeacher(root);
		}
	}

	document.querySelectorAll('[data-school-schedule]').forEach(init);

	if (window.schoolScheduleEventsBound) { return; }
	window.schoolScheduleEventsBound = true;

	document.addEventListener('change', event => {
		const root = event.target.closest('[data-school-schedule]');
		if (!root) { return; }
		if (event.target.matches('[data-schedule-site]')) {
			if (root.dataset.schoolSchedule === 'admin') {
				loadAdmin(root);
			} else {
				root.querySelector('[data-schedule-student]').value = '';
				loadTeacher(root, '');
			}
		} else if (event.target.matches('[data-schedule-student]')) {
			loadTeacher(root, event.target.value);
		}
	});

	document.addEventListener('click', event => {
		const root = event.target.closest('[data-school-schedule]');
		if (!root) { return; }
		if (event.target.matches('[data-schedule-add]')) {
			const container = root.querySelector('[data-schedule-template]');
			const addCell = container.querySelector('.school-schedule-add-cell');
			const templateSlot = Number(root.dataset.nextTemplateSlot);
			const timeCell = document.createElement('div');
			timeCell.className = 'school-schedule-grid-time';
			timeCell.textContent = text('new_block');
			container.insertBefore(timeCell, addCell);
			container.insertBefore(adminPeriodCell(root, null, templateSlot), addCell);
			root.dataset.nextTemplateSlot = String(templateSlot + 1);
		} else if (event.target.matches('[data-schedule-cancel]')) {
			loadAdmin(root);
		} else if (event.target.matches('[data-schedule-save]')) {
			const row = event.target.closest('[data-schedule-period]');
			const values = {
				site_id: root.querySelector('[data-schedule-site]').value,
				period_id: row.dataset.periodId,
				template_slot: row.dataset.templateSlot,
				block_type: row.querySelector('[data-period-type]').value,
				start_time: row.querySelector('[data-period-time="start_time"]').value,
				end_time: row.querySelector('[data-period-time="end_time"]').value
			};
			request(root, 'schedule_period_save', values, () => {
				loadAdmin(root, 'saved');
			});
		} else if (event.target.matches('[data-schedule-delete]')) {
			const row = event.target.closest('[data-schedule-period]');
			request(root, 'schedule_period_delete', {
				site_id: root.querySelector('[data-schedule-site]').value,
				period_id: row.dataset.periodId
			}, () => {
				loadAdmin(root, 'saved');
			});
		} else if (event.target.matches('[data-schedule-attendance]')) {
			const next = event.target.dataset.present === '1' ? '0' : '1';
			request(root, 'schedule_teacher_toggle', {
				site_id: root.querySelector('[data-schedule-site]').value,
				child_id: root.querySelector('[data-schedule-student]').value,
				period_id: event.target.dataset.periodId,
				present: next
			}, () => {
				loadTeacher(root, root.querySelector('[data-schedule-student]').value, 'saved');
			});
		}
	});
})();
