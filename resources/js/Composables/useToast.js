import { reactive } from 'vue';

const state = reactive({ items: [] });
const timers = {};
const timestamps = {};

export default function useToast() {
    function add(notification) {
        const id = Date.now().toString(36) + Math.random().toString(36).substr(2, 5);
        const item = {
            id,
            type: 'info',
            title: '',
            message: '',
            duration: 5000,
            dismissible: true,
            group: null,
            ...notification,
        };

        if (item.group) {
            dismissGroup(item.group);
        }

        state.items.push(item);
        scheduleRemoval(id, item.duration);
    }

    function dismissGroup(group) {
        const toRemove = state.items.filter((item) => item.group === group);
        toRemove.forEach((item) => remove(item.id));
    }

    function scheduleRemoval(id, delay) {
        if (delay > 0) {
            timestamps[id] = { start: Date.now(), remaining: delay };
            timers[id] = setTimeout(() => remove(id), delay);
        }
    }

    function remove(id) {
        clearSchedule(id);
        const index = state.items.findIndex((item) => item.id === id);
        if (index !== -1) {
            state.items.splice(index, 1);
        }
    }

    function clearSchedule(id) {
        if (timers[id]) {
            clearTimeout(timers[id]);
            delete timers[id];
        }
        delete timestamps[id];
    }

    function pauseTimer(id) {
        if (timers[id] && timestamps[id]) {
            const elapsed = Date.now() - timestamps[id].start;
            timestamps[id].remaining = Math.max(timestamps[id].remaining - elapsed, 0);
            clearTimeout(timers[id]);
            delete timers[id];
        }
    }

    function resumeTimer(id) {
        if (!timers[id] && timestamps[id] && timestamps[id].remaining > 0) {
            timestamps[id].start = Date.now();
            timers[id] = setTimeout(() => remove(id), timestamps[id].remaining);
        }
    }

    return { state, add, remove, pauseTimer, resumeTimer };
}
