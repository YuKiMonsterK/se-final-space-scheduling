const calendar = document.querySelector('.calendar-scroll');
const hourHeight = document.querySelector('.time-axis > div').offsetHeight;
const opens = Number(calendar.dataset.opens);
const closes = Number(calendar.dataset.closes);
const courses = Array.from(calendar.querySelectorAll('.course'));
const firstStart = courses.length
    ? Math.min(...courses.map((course) => Number(course.style.getPropertyValue('--start'))))
    : 0;
calendar.scrollTop = Math.max(0, Math.floor(firstStart / 60) - 1) * hourHeight;

const moveForm = document.querySelector('#move-course');
if (moveForm) {
    const preview = document.createElement('div');
    preview.className = 'move-preview';
    preview.setAttribute('aria-hidden', 'true');
    let draggedCourse = null;
    let saving = false;
    const status = document.querySelector('#move-status');
    const days = Array.from(calendar.querySelectorAll('.calendar-day'));

    async function saveMove(course, day, start) {
        if (saving) return;
        saving = true;
        status.textContent = '儲存中…';
        const data = new FormData(moveForm);
        data.set('id', course.dataset.id);
        data.set('booking_date', day.dataset.date);
        data.set('start_time', formatTime(start));

        try {
            const response = await fetch(moveForm.getAttribute('action'), { method: 'POST', body: data });
            if (response.status === 409 || response.status === 422) {
                status.textContent = await response.text();
                return;
            }
            if (!response.ok || !new URL(response.url).searchParams.has('saved')) {
                throw new Error('Move failed');
            }
            const updated = new DOMParser().parseFromString(await response.text(), 'text/html');
            const updatedDays = updated.querySelectorAll('.calendar-day');
            const updatedConflicts = updated.querySelector('#schedule-conflicts');
            const updatedCourses = updated.querySelector('#schedule-courses');
            if (updatedDays.length !== days.length || !updatedConflicts || !updatedCourses) {
                throw new Error('Calendar missing from response');
            }
            const scrollTop = calendar.scrollTop;
            const scrollLeft = calendar.scrollLeft;
            days.forEach((column, index) => {
                column.replaceChildren(...updatedDays[index].children);
            });
            document.querySelector('#schedule-conflicts').replaceWith(updatedConflicts);
            document.querySelector('#schedule-courses').replaceWith(updatedCourses);
            calendar.scrollTop = scrollTop;
            calendar.scrollLeft = scrollLeft;
            calendar.querySelectorAll('.course').forEach(bindCourse);
            status.textContent = '已移到 ' + day.dataset.date + ' ' + formatTime(start) + '。';
        } catch {
            status.textContent = '無法確認移動結果，請重新整理週曆確認。';
        } finally {
            saving = false;
        }
    }

    function targetMinute(event, day) {
        const y = event.clientY - day.getBoundingClientRect().top;
        return opens + Math.max(0, Math.min(closes - opens - 15, Math.floor(y / (hourHeight / 4)) * 15));
    }

    function formatTime(minute) {
        const hour = String(Math.floor(minute / 60)).padStart(2, '0');
        return hour + ':' + String(minute % 60).padStart(2, '0');
    }

    function bindCourse(course) {
        course.addEventListener('dragstart', (event) => {
            if (saving) { event.preventDefault(); return; }
            draggedCourse = course;
            event.dataTransfer.setData('text/plain', course.dataset.id);
            event.dataTransfer.effectAllowed = 'move';
            course.classList.add('is-dragging');
        });
        course.addEventListener('dragend', () => {
            course.classList.remove('is-dragging');
            preview.remove();
            draggedCourse = null;
        });
    }
    courses.forEach(bindCourse);

    days.forEach((day) => {
        day.addEventListener('dragover', (event) => {
            if (!draggedCourse) return;
            event.preventDefault();
            const start = targetMinute(event, day);
            const end = start + Number(draggedCourse.dataset.length);
            event.dataTransfer.dropEffect = end <= closes ? 'move' : 'none';
            preview.style.setProperty('--start', start - opens);
            preview.classList.toggle('invalid', end > closes);
            preview.textContent = end <= closes ? formatTime(start) + '–' + formatTime(end) : '課程會超過 22:00';
            if (preview.parentElement !== day) day.append(preview);
        });
        day.addEventListener('dragleave', (event) => {
            if (preview.parentElement === day && !day.contains(event.relatedTarget)) preview.remove();
        });
        day.addEventListener('drop', (event) => {
            if (!draggedCourse) return;
            event.preventDefault();
            const start = targetMinute(event, day);
            if (start + Number(draggedCourse.dataset.length) > closes) return;
            saveMove(draggedCourse, day, start);
        });
    });
}
