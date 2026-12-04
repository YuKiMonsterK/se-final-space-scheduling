let draggedCourse = null;

document.querySelectorAll('.course[draggable="true"]').forEach((course) => {
    course.addEventListener('dragstart', (event) => {
        draggedCourse = course.dataset.id;
        event.dataTransfer.setData('text/plain', draggedCourse);
        event.dataTransfer.effectAllowed = 'move';
    });
    course.addEventListener('dragend', () => {
        draggedCourse = null;
        document.querySelectorAll('.drop.over').forEach((zone) => zone.classList.remove('over'));
    });
});

document.querySelectorAll('.drop').forEach((zone) => {
    zone.addEventListener('dragover', (event) => {
        if (!draggedCourse) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        zone.classList.add('over');
    });
    zone.addEventListener('dragleave', (event) => {
        if (!zone.contains(event.relatedTarget)) zone.classList.remove('over');
    });
    zone.addEventListener('drop', (event) => {
        if (!draggedCourse) return;
        event.preventDefault();
        zone.elements.id.value = draggedCourse;
        zone.requestSubmit();
    });
});
