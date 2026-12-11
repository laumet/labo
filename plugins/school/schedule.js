(function () {
	const days = ['mon', 'tue', 'wed', 'thu', 'fri'];
	const blockTypes = ['before_school', 'lesson', 'short_break', 'long_break', 'midday_break', 'meal_break', 'after_school'];
	const text = key => {
		const translationKey = key.startsWith('school.schedule.') ? key : `school.schedule.${key}`;
		return typeof labT === 'function' ? labT(translationKey) : translationKey;
	};

	function status(root, value) {
		const element = root.scheduleStatusTarget || root.querySelector('[data-schedule-status]');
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

	function siteOf(root) {
		return root.querySelector('[data-schedule-site]').value;
	}

	function resetTeacher(root) {
		const entity = root.querySelector('[data-schedule-entity]');
		entity.replaceChildren(placeholderOption(text('choose_schedule')));
		entity.disabled = true;
		root.querySelector('[data-schedule-classes]').replaceChildren();
		closeEditor(root);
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
			closeEditor(root);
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

	// a lesson cell shows its lessons, the presence button of a student and, when the schedule can be edited, an edit button
	// that opens the splash of a new lesson in this period (no text, no time)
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
			// an empty cell: its edit button (a new lesson); a cell with lessons: the edit button of each lesson
			if (view.editable && !view.lessons.some(lesson => lesson.period_id === period.id)) {
				cell.appendChild(lessonEditButton(root, period));
			}
			return cell;
		}
		cell.classList.add('school-schedule-readonly-block', `is-${period.block_type}`);
		return cell;
	}

	// the edit button of the application (an edit element: the pen and the size of modules/css/main.css)
	function editButton(className) {
		const element = document.createElement('edit');
		element.className = className;
		element.title = text('edit_lesson');
		element.setAttribute('aria-label', text('edit_lesson'));
		element.setAttribute('role', 'button');
		element.tabIndex = 0;
		return element;
	}

	// the edit button of a lesson cell: the splash of a new lesson in this period (a lesson already there: its Edit button)
	function lessonEditButton(root, period) {
		const element = editButton('school-schedule-edit-cell');
		element.dataset.lessonNew = String(period.id);
		return element;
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
			const edit = editButton('school-schedule-edit');
			edit.dataset.lessonEdit = String(lesson.id);
			card.appendChild(edit);
		}
		return card;
	}

	// the splash of a lesson, built like the splash of a field (modules/js/field_opener.js, the classes lab_opener_*: head with
	// the tools, movable by its title bar, Escape closes, Ctrl+Enter validates). A new lesson of a period (edit button of
	// the cell) or the lesson itself (edit). It holds all the content: the text, the class, and the teachers and students of
	// the class (its members); the schedule asked stays linked to the lesson (checked and locked)
	function openEditor(root, lesson, period) {
		closeEditor(root);
		const view = root.scheduleView;
		const splash = document.createElement('div');
		splash.className = 'lab_opener_splash school-schedule-lesson-splash';
		splash.innerHTML = '<div class="lab_opener_bg"></div><div class="lab_opener_box" role="dialog" aria-modal="true">'
			+ '<div class="lab_opener_head"><strong></strong><span class="lab_opener_tools">'
			+ '<span class="lab_opener_remove" role="button"></span><span class="lab_opener_valid" role="button"></span><span class="lab_opener_close" role="button"></span></span></div>'
			+ '<div class="lab_opener_body"></div><p class="lab_opener_status" role="alert"></p></div>';
		splash.querySelector('.lab_opener_head strong').textContent = `${text(lesson ? 'edit_lesson' : 'new_lesson')} · ${text(`day.${days[period.weekday - 1]}`)} · ${period.start_time}–${period.end_time}`;
		const removeButton = splash.querySelector('.lab_opener_tools .lab_opener_remove');
		removeButton.hidden = !lesson;
		removeButton.style.backgroundImage = `url('${root.dataset.iconRemove}')`;
		labSetText(removeButton, 'school.schedule.remove_lesson', 'data-i18n-title');
		labSetText(splash.querySelector('.lab_opener_valid'), 'opener.valid', 'data-i18n-title');
		labSetText(splash.querySelector('.lab_opener_close'), 'opener.close', 'data-i18n-title');

		const content = document.createElement('input');
		content.type = 'text';
		content.maxLength = 255;
		content.value = lesson ? lesson.content : '';
		const classSelect = document.createElement('select');
		const teachers = document.createElement('div');
		teachers.className = 'school-schedule-checks';
		const students = document.createElement('div');
		students.className = 'school-schedule-checks';
		const body = splash.querySelector('.lab_opener_body');
		body.append(line(text('lesson_text'), content), line(text('class'), classSelect),
			group(text('teachers_of_class'), teachers), group(text('students_of_class'), students));

		// the class of the lesson, else the class of the schedule (a class), else the first class of the student or teacher
		const links = lesson ? { teachers: lesson.teachers, students: lesson.students } : { teachers: [], students: [] };
		const classes = view.classes.slice();
		if (lesson && lesson.class && !classes.some(item => item.id === lesson.class.id)) { classes.push(lesson.class); }
		let classId = null;
		if (lesson && lesson.class) {
			classId = lesson.class.id;
		} else if (view.kind === 'class') {
			classId = Number(view.entityId);
		} else if (classes.length > 0) {
			classId = classes[0].id;
		}
		fillOptions(classSelect, classes, classId === null ? [] : [classId], text('no_class'));
		const boxes = { classSelect, teachers, students };
		renderMembers(root, boxes, links, {
			teachers: links.teachers.map(teacher => teacher.id),
			students: links.students.map(student => student.id)
		});

		const save = () => saveLesson(root, {
			lessonId: lesson ? String(lesson.id) : '',
			periodId: String(period.id),
			content: content.value,
			classId: classSelect.value,
			studentIds: checkedIds(students),
			teacherIds: checkedIds(teachers)
		});
		const keys = event => {
			if (event.key === 'Escape') { event.preventDefault(); closeEditor(root); }
			else if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) { event.preventDefault(); save(); }
		};
		splash.querySelector('.lab_opener_close').addEventListener('click', () => closeEditor(root));
		splash.querySelector('.lab_opener_bg').addEventListener('click', () => closeEditor(root));
		splash.querySelector('.lab_opener_valid').addEventListener('click', save);
		removeButton.addEventListener('click', () => removeLesson(root, lesson));
		classSelect.addEventListener('change', () => renderMembers(root, boxes, links));
		document.addEventListener('keydown', keys, true);
		root.scheduleSplash = { element: splash, keys };
		root.scheduleStatusTarget = splash.querySelector('.lab_opener_status');
		document.body.appendChild(splash);
		content.focus();
	}

	function line(label, control) {
		const element = document.createElement('label');
		element.className = 'school-schedule-line';
		const name = document.createElement('span');
		name.textContent = label;
		element.append(name, control);
		return element;
	}

	function group(label, container) {
		const element = document.createElement('div');
		element.className = 'school-schedule-group';
		const title = document.createElement('strong');
		title.textContent = label;
		element.append(title, container);
		return element;
	}

	function checkedIds(container) {
		return Array.from(container.querySelectorAll('input:checked')).map(input => Number(input.value));
	}

	// the teachers and students of the class selected, plus those already on the lesson (even outside the class), with
	// the one the schedule asked (checked and locked, so that the lesson stays in it). checked: the boxes to check (the
	// first time), else those checked now
	function renderMembers(root, boxes, links, checked = null) {
		const view = root.scheduleView;
		const lists = root.scheduleLists;
		const classId = Number(boxes.classSelect.value) || null;
		const member = (classId === null ? null : lists.members.find(item => item.class_id === classId)) || { teachers: [], students: [] };
		const teacherRequired = view.kind === 'teacher' ? Number(view.entityId) : null;
		const studentRequired = view.kind === 'student' ? Number(view.entityId) : null;
		const offered = (members, all, linked, requiredId) => {
			const items = members.slice();
			linked.concat(all.filter(item => item.id === requiredId)).forEach(item => {
				if (!items.some(other => other.id === item.id)) { items.push(item); }
			});
			return items;
		};
		const current = checked || { teachers: checkedIds(boxes.teachers), students: checkedIds(boxes.students) };
		fillChecks(boxes.teachers, offered(member.teachers, lists.teachers, links.teachers, teacherRequired), current.teachers, teacherRequired);
		fillChecks(boxes.students, offered(member.students, lists.students, links.students, studentRequired), current.students, studentRequired);
	}

	function fillChecks(container, items, checked, requiredId) {
		container.replaceChildren();
		items.forEach(item => {
			const label = document.createElement('label');
			label.className = 'school-schedule-check';
			const box = document.createElement('input');
			box.type = 'checkbox';
			box.value = String(item.id);
			box.checked = checked.includes(item.id) || item.id === requiredId;
			box.disabled = item.id === requiredId;
			label.appendChild(box);
			label.appendChild(document.createTextNode(` ${item.label}`));
			container.appendChild(label);
		});
	}

	function closeEditor(root) {
		const open = root.scheduleSplash;
		if (!open) { return; }
		document.removeEventListener('keydown', open.keys, true);
		open.element.remove();
		root.scheduleSplash = null;
		root.scheduleStatusTarget = null;
	}

	// the lesson of the splash, with the schedule it is saved from; the page is loaded again when it is saved
	function saveLesson(root, values) {
		const kind = root.dataset.scheduleKind;
		const entityId = root.dataset.scheduleEntity;
		request(root, 'schedule_lesson_save', {
			site_id: siteOf(root),
			kind: kind,
			entity_id: entityId,
			lesson_id: values.lessonId,
			period_id: values.periodId,
			content: values.content,
			class_id: values.classId,
			student_ids: values.studentIds,
			teacher_ids: values.teacherIds
		}, () => {
			closeEditor(root);
			loadSchedule(root, kind, entityId, 'saved');
		});
	}

	function removeLesson(root, lesson) {
		if (!window.confirm(text('confirm_remove_lesson'))) { return; }
		const kind = root.dataset.scheduleKind;
		const entityId = root.dataset.scheduleEntity;
		request(root, 'schedule_lesson_delete', {
			site_id: siteOf(root),
			kind: kind,
			entity_id: entityId,
			lesson_id: String(lesson.id)
		}, () => {
			closeEditor(root);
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

	document.addEventListener('keydown', event => {
		if (event.key === 'Enter' && event.target.matches('edit[role="button"]')) { event.target.click(); }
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
		} else if (event.target.matches('[data-lesson-new]')) {
			openEditor(root, null, root.scheduleView.periods.find(period => String(period.id) === event.target.dataset.lessonNew));
		} else if (event.target.matches('[data-lesson-edit]')) {
			const lesson = root.scheduleView.lessons.find(item => String(item.id) === event.target.dataset.lessonEdit);
			openEditor(root, lesson, root.scheduleView.periods.find(period => period.id === lesson.period_id));
		}
	});
})();
