// Guided tours with Driver.js. The page provides window.FigureToursData
// (tours for this page, which one to start, labels); completion and skips
// are recorded so a tour starts by itself only once per version.
import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';

function record(data, key, status) {
    const token = document.querySelector('meta[name=csrf-token]')?.content;
    fetch(data.progressUrl.replace('__KEY__', encodeURIComponent(key)), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
        body: JSON.stringify({ status }),
    }).catch(() => {});
}

export function start(key) {
    const data = window.FigureToursData;
    const tour = data?.here.find((t) => t.key === key);
    if (!tour) return;

    const steps = tour.steps
        .filter((s) => !s.element || document.querySelector(s.element))
        .map((s) => ({ element: s.element || undefined, popover: { title: s.title, description: s.text } }));
    if (!steps.length) return;

    let finished = false;
    const d = driver({
        showProgress: steps.length > 1,
        allowClose: true,
        nextBtnText: data.labels.next,
        prevBtnText: data.labels.prev,
        doneBtnText: data.labels.done,
        steps,
        onNextClick: () => {
            if (!d.hasNextStep()) finished = true;
            d.moveNext();
        },
        onDestroyed: () => record(data, key, finished ? 'completed' : 'skipped'),
    });
    d.drive();
}

export function boot() {
    window.FigureTours = { start };
    const data = window.FigureToursData;
    if (data?.autostart) setTimeout(() => start(data.autostart), 400);
}
