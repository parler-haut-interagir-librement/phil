// The arithmetic of the timer, apart from the page so that Node's test runner reads it.

// The minutes left at which the time is said aloud, the last being zero.
export const ANNOUNCED = [10, 5, 1];

// The seconds left as "m:ss", never below zero.
export function format(seconds) {
    const left = Math.max(0, Math.floor(seconds));
    const minutes = Math.floor(left / 60);

    return `${minutes}:${String(left % 60).padStart(2, '0')}`;
}

// The seconds left at an instant, from the seconds the server gave and the instant the page read them.
export function remaining(serverSeconds, startedAt, now) {
    return Math.max(0, serverSeconds - Math.floor((now - startedAt) / 1000));
}

// The minutes to say aloud when the time goes from `before` to `after` seconds left: one of the announced minutes
// crossed, or 0 when the time runs out, else null.
export function announcement(before, after) {
    if (before > 0 && after <= 0) {
        return 0;
    }

    for (const minutes of ANNOUNCED) {
        if (before > minutes * 60 && after <= minutes * 60) {
            return minutes;
        }
    }

    return null;
}
