import { useCallback, useSyncExternalStore } from 'react';

// shortcut: favourites live in this browser only; move to a user column if people want them on every device.
const KEY = 'sledeci:nav-favourites';
const listeners = new Set<() => void>();
let cache: string | null | undefined;

function read(): string {
    if (cache === undefined) {
        try {
            cache = window.localStorage.getItem(KEY);
        } catch {
            cache = null;
        }
    }

    return cache ?? '[]';
}

function subscribe(listener: () => void) {
    listeners.add(listener);

    const onStorage = (event: StorageEvent) => {
        if (event.key === KEY) {
            cache = event.newValue;
            listener();
        }
    };
    window.addEventListener('storage', onStorage);

    return () => {
        listeners.delete(listener);
        window.removeEventListener('storage', onStorage);
    };
}

/** Pinned sidebar items, by item title, in the order they were pinned. */
export function useNavFavourites() {
    const raw = useSyncExternalStore(subscribe, read, () => '[]');
    let favourites: string[] = [];

    try {
        const parsed: unknown = JSON.parse(raw);
        favourites = Array.isArray(parsed) ? parsed.filter((v): v is string => typeof v === 'string') : [];
    } catch {
        favourites = [];
    }

    const toggle = useCallback(
        (title: string) => {
            const next = favourites.includes(title)
                ? favourites.filter((t) => t !== title)
                : [...favourites, title];
            cache = JSON.stringify(next);

            try {
                window.localStorage.setItem(KEY, cache);
            } catch {
                // Private mode or full storage: keep the pin for this session only.
            }

            listeners.forEach((listener) => listener());
        },
        [favourites],
    );

    return { favourites, isFavourite: (title: string) => favourites.includes(title), toggle };
}
