
document.addEventListener('DOMContentLoaded', function () {

    const workspace = document.querySelector(
        '.verification-page'
    );

    if (!workspace) {
        return;
    }

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;

    if (reducedMotion) {
        return;
    }


    // ==========================================
    // SMOOTH NUMBER COUNTERS
    // ==========================================

    const counters = workspace.querySelectorAll(
        '.vw-counter'
    );

    counters.forEach(function (counter, index) {

        const target = Number(counter.dataset.count);

        if (
            !Number.isSafeInteger(target) ||
            target <= 0
        ) {
            return;
        }

        const duration = 1900;

        counter.textContent = '0';

        setTimeout(function () {

            let startTime = null;

            function animate(timestamp) {

                if (startTime === null) {
                    startTime = timestamp;
                }

                const progress = Math.min(
                    (timestamp - startTime) / duration,
                    1
                );

                const eased = 1 - Math.pow(
                    1 - progress,
                    3
                );

                counter.textContent = Math.floor(
                    target * eased
                ).toLocaleString('en-US');

                if (progress < 1) {

                    requestAnimationFrame(animate);

                } else {

                    counter.textContent =
                        target.toLocaleString('en-US');

                }

            }

            requestAnimationFrame(animate);

        }, 250 + index * 100);

    });


    // ==========================================
    // ANIMATED DONUT CHART
    // ==========================================

    const segments = workspace.querySelectorAll(
        '.vw-donut-segment'
    );

    const chartSegments = [];

    segments.forEach(function (segment) {

        const originalValue = segment.getAttribute(
            'stroke-dasharray'
        );

        if (!originalValue) {
            return;
        }

        const radius = Number(
            segment.getAttribute('r')
        );

        const circumference =
            2 * Math.PI * radius;

        chartSegments.push({
            element: segment,
            originalValue: originalValue
        });

        segment.setAttribute(
            'stroke-dasharray',
            `0 ${circumference}`
        );

    });

    setTimeout(function () {

        chartSegments.forEach(function (item) {

            item.element.setAttribute(
                'stroke-dasharray',
                item.originalValue
            );

        });

    }, 450);

});
