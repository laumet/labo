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
		Object.entries(values).forEach(([key, value]) => {
			if (Array.isArray(value)) {
				value.forEach(item => form.append(`${key}[]`, String(item)));
			} else {
				form.append(key, String(value));
			}
		});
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

	function placeholderOption(label) {
		const option = document.createElement('option');
		option.value = '';
		option.textContent = label;
		return option;
	}

	// the teachers and students of the lists, in two groups: the value is "teacher:id" or "student:id"
	function entityGroup(label, items, kind) {
		const group = document.createElement('optgroup');
		group.label = label;
		items.forEach(item => {
			const option = document.createElement('option');
			option.value = `${kind}:${item.id}`;
			option.textContent = item.label;
			group.appendChild(option);
		});
		return group;
	}

	// options of a select; the ids selected are those of the list (label or name)
	function fillOptions(select, items, selectedIds, placeholder = null) {
		const selected = selectedIds.map(String);
		select.replaceChildren();
		if (placeholder !== null) { select.appendChild(placeholderOption(placeholder)); }
		items.forEach(item => {
			const option = document.createElement('option');
			option.value = String(item.id);
			option.textContent = item.label || item.name;
			option.selected = selected.includes(String(item.id));
			select.appendChild(option);
		});
	}

	function selectedValues(select) {
		return Array.from(select.selectedOptions).map(option => Number(option.value));
	}

	function siteOf(root) {
		return root.querySelector('[data-schedule-site]').value;
	}

	function resetTeacher(root) {
		const entity = root.querySelector('[data-schedule-entity]');
		entity.replaceChildren(placeholderOption(text('choose_schedule')));
		entity.disabled = true;
		root.querySelector('[data-schedule-classes]').replaceChildren();
		hideEditor(root);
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

	// the lists of the site and, when a schedule is asked (kind = class, student or teacher), its lessons; the lists
	// are kept on the root for the editor, the view (lessons, periods) for the buttons of the grid
	function loadSchedule(root, kind = '', entityId = '', successMessage = '') {
		const siteId = siteOf(root);
		if (!siteId) {
			resetTeacher(root);
			status(root, '');
			return;
		}
		request(root, 'schedule_get', { site_id: siteId, kind: kind, entity_id: entityId }, data => {
			if (siteOf(root) !== siteId) { return; }
			data.kind = kind;
			data.entityId = String(entityId);
			data.editable = Boolean(data.editable) && !rootIsReadOnly(root);
			root.scheduleLists = data.lists;
			root.scheduleView = data;
			root.dataset.scheduleKind = kind;
			root.dataset.scheduleEntity = data.entityId;
			renderLists(root, data.lists, kind, data.entityId);
			renderWeek(root, kind ? data : null);
			hideEditor(root);
			status(root, successMessage);
		});
	}

	function renderLists(root, lists, kind, entityId) {
		const entity = root.querySelector('[data-schedule-entity]');
		entity.replaceChildren(placeholderOption(text('choose_schedule')),
			entityGroup(text('teachers'), lists.teachers, 'teacher'),
			entityGroup(text('students'), lists.students, 'student'));
		entity.disabled = false;
		entity.value = kind === 'class' || kind === '' ? '' : `${kind}:${entityId}`;
		const classes = root.querySelector('[data-schedule-classes]');
		classes.replaceChildren();
		lists.classes.forEach(item => {
			const element = button(item.name, 'school-schedule-class');
			element.dataset.scheduleClass = String(item.id);
			element.setAttribute('aria-pressed', String(kind === 'class' && entityId === String(item.id)));
			classes.appendChild(element);
		});
	}

	// the week: one row per block of the day (template slot), a lesson cell lists its lessons
	function renderWeek(root, view) {
		const week = root.querySelector('[data-schedule-week]');
		week.replaceChildren();
		week.classList.add('school-schedule-board');
		boardHeader(week);
		if (!view) { return; }
		const slots = new Map();
		view.periods.forEach(period => {
			const slot = Number(period.template_slot);
			slots.set(slot, (slots.get(slot) || []).concat(period));
		});
		const firstStart = periods => periods.map(period => period.start_time).sort()[0];
		Array.from(slots.values()).sort((a, b) => firstStart(a).localeCompare(firstStart(b))).forEach(periods => {
			addBoardTimeCell(week, periods[0], 0);
			days.forEach((_, offset) => {
				week.appendChild(periodCell(root, view, periods.find(period => Number(period.weekday) === offset + 1) || null));
			});
		});
		if (slots.size === 0) {
			const empty = document.createElement('p');
			empty.className = 'school-schedule-empty';
			empty.textContent = text('no_periods');
			week.appendChild(empty);
		}
	}

	function periodCell(root, view, period) {
		const cell = document.createElement('div');
		cell.className = 'school-schedule-grid-cell';
		if (!period) { return cell; }
		if (period.block_type === 'lesson') {
			cell.classList.add('school-schedule-lesson-block');
			view.lessons.filter(lesson => lesson.period_id === period.id)
				.forEach(lesson => cell.appendChild(lessonCard(root, view, lesson)));
			if (view.kind === 'student') {
				const present = view.selected.includes(period.id);
				const slot = button(`${text('block.lesson')} · ${text(present ? 'at_school' : 'not_at_school')}`, 'school-schedule-attendance');
				slot.dataset.scheduleAttendance = '';
				slot.dataset.periodId = String(period.id);
				slot.dataset.present = present ? '1' : '0';
				slot.setAttribute('aria-pressed', String(present));
				slot.disabled = !view.editable;
				cell.appendChild(slot);
			}
			if (view.editable) {
				const add = button(text('add_lesson'), 'school-schedule-add-lesson');
				add.dataset.lessonAdd = String(period.id);
				cell.appendChild(add);
			}
		} else {
			cell.classList.add('school-schedule-readonly-block', `is-${period.block_type}`);
			const label = document.createElement('span');
			label.textContent = text(`block.${period.block_type}`);
			cell.appendChild(label);
		}
		const time = document.createElement('small');
		time.textContent = `${period.start_time}–${period.end_time}`;
		cell.appendChild(time);
		return cell;
	}

	function lessonCard(root, view, lesson) {
		const card = document.createElement('div');
		card.className = 'school-schedule-lesson';
		if (!lesson.direct) { card.classList.add('is-from-class'); }
		const title = document.createElement('strong');
		title.textContent = lesson.content || (lesson.class ? lesson.class.name : text('lesson'));
		card.appendChild(title);
		[
			lesson.content && lesson.class ? lesson.class.name : '',
			lesson.students.map(student => student.label).join(', '),
			lesson.teachers.map(teacher => teacher.label).join(', ')
		].filter(Boolean).forEach(line => {
			const element = document.createElement('span');
			element.textContent = line;
			card.appendChild(element);
		});
		if (!lesson.direct) {
			const note = document.createElement('small');
			note.textContent = text('from_class');
			card.appendChild(note);
		}
		if (view.editable && lesson.direct) {
			const edit = button(text('edit_lesson'));
			edit.dataset.lessonEdit = String(lesson.id);
			card.appendChild(edit);
		}
		return card;
	}

	// the editor: a lesson (edit) or a new one in a period; the schedule asked is linked to it (selected)
	function openEditor(root, lesson, period) {
		const view = root.scheduleView;
		const form = root.querySelector('[data-schedule-editor]');
		const lists = root.scheduleLists;
		const linkedStudents = lesson ? lesson.students : [];
		const linkedTeachers = lesson ? lesson.teachers : [];
		const withLinked = (items, linked) => items.concat(linked.filter(item => !items.some(other => other.id === item.id)));
		const kind = view.kind;
		form.dataset.lessonId = lesson ? String(lesson.id) : '';
		form.dataset.periodId = String(period.id);
		form.querySelector('[data-schedule-editor-title]').textContent = text(lesson ? 'edit_lesson' : 'new_lesson');
		form.querySelector('[data-schedule-editor-period]').textContent = `${text(`day.${days[period.weekday - 1]}`)} · ${period.start_time}–${period.end_time}`;
		form.querySelector('[data-lesson-content]').value = lesson ? lesson.content : '';
		const classId = lesson && lesson.class ? lesson.class.id : (kind === 'class' ? Number(view.entityId) : null);
		fillOptions(form.querySelector('[data-lesson-class]'), lists.classes, classId === null ? [] : [classId], text('no_class'));
		fillOptions(form.querySelector('[data-lesson-students]'), withLinked(lists.students, linkedStudents),
			linkedStudents.map(student => student.id).concat(kind === 'student' ? [Number(view.entityId)] : []));
		fillOptions(form.querySelector('[data-lesson-teachers]'), withLinked(lists.teachers, linkedTeachers),
			linkedTeachers.map(teacher => teacher.id).concat(kind === 'teacher' ? [Number(view.entityId)] : []));
		form.querySelector('[data-lesson-remove]').hidden = !lesson;
		form.hidden = false;
		form.querySelector('[data-lesson-content]').focus();
	}

	function hideEditor(root) {
		const form = root.querySelector('[data-schedule-editor]');
		form.hidden = true;
		form.dataset.lessonId = '';
		form.dataset.periodId = '';
	}

	function saveLesson(root, form) {
		const kind = root.dataset.scheduleKind;
		const entityId = root.dataset.scheduleEntity;
		request(root, 'schedule_lesson_save', {
			site_id: siteOf(root),
			kind: kind,
			entity_id: entityId,
			lesson_id: form.dataset.lessonId,
			period_id: form.dataset.periodId,
			content: form.querySelector('[data-lesson-content]').value,
			class_id: form.querySelector('[data-lesson-class]').value,
			student_ids: selectedValues(form.querySelector('[data-lesson-students]')),
			teacher_ids: selectedValues(form.querySelector('[data-lesson-teachers]'))
		}, () => {
			loadSchedule(root, kind, entityId, 'saved');
		});
	}

	function init(root) {
		if (root.dataset.scheduleReady || !root.querySelector('[data-schedule-site]')) { return; }
		root.dataset.scheduleReady = '1';
		if (root.dataset.schoolSchedule === 'admin') {
			loadAdmin(root);
			return;
		}
		const site = root.querySelector('[data-schedule-site]');
		if (!site.value && site.options.length === 2) { site.value = site.options[1].value; }
		loadSchedule(root);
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
				loadSchedule(root);
			}
		} else if (event.target.matches('[data-schedule-entity]')) {
			const [kind = '', entityId = ''] = event.target.value.split(':');
			loadSchedule(root, kind, entityId);
		}
	});

	document.addEventListener('submit', event => {
		const root = event.target.closest('[data-school-schedule]');
		if (!root || !event.target.matches('[data-schedule-editor]')) { return; }
		event.preventDefault();
		saveLesson(root, event.target);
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
			const studentId = root.dataset.scheduleEntity;
			request(root, 'schedule_teacher_toggle', {
				site_id: siteOf(root),
				child_id: studentId,
				period_id: event.target.dataset.periodId,
				present: next
			}, () => {
				loadSchedule(root, 'student', studentId, 'saved');
			});
		} else if (event.target.matches('[data-schedule-class]')) {
			loadSchedule(root, 'class', event.target.dataset.scheduleClass);
		} else if (event.target.matches('[data-lesson-add]')) {
			openEditor(root, null, root.scheduleView.periods.find(period => String(period.id) === event.target.dataset.lessonAdd));
		} else if (event.target.matches('[data-lesson-edit]')) {
			const lesson = root.scheduleView.lessons.find(item => String(item.id) === event.target.dataset.lessonEdit);
			openEditor(root, lesson, root.scheduleView.periods.find(period => period.id === lesson.period_id));
		} else if (event.target.matches('[data-lesson-cancel]')) {
			hideEditor(root);
		} else if (event.target.matches('[data-lesson-remove]')) {
			const form = root.querySelector('[data-schedule-editor]');
			if (!window.confirm(text('confirm_remove_lesson'))) { return; }
			request(root, 'schedule_lesson_delete', {
				site_id: siteOf(root),
				kind: root.dataset.scheduleKind,
				entity_id: root.dataset.scheduleEntity,
				lesson_id: form.dataset.lessonId
			}, () => {
				loadSchedule(root, root.dataset.scheduleKind, root.dataset.scheduleEntity, 'saved');
			});
		}
	});
})();
