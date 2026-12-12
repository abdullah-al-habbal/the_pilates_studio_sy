// public/js/scheduler/main.js
document.addEventListener('DOMContentLoaded', () => {
    const { state, ui, events, urlState } = window.Scheduler;

    const restored = urlState?.read?.();
    if (restored) {
        state.selectedDate = restored.date;
        state.meta.current_page = restored.page;
        state.selectedInstructorId = restored.instructorId;
        state.selectedCategoryId = restored.categoryId;
    }

    ui.val('input-date', state.selectedDate);
    urlState?.sync?.({ mode: 'replace' });

    events.bind();
    events.loadInstructors();
    events.loadCategories();
    events.initFlatpickr();
    events.loadSessions();
});
