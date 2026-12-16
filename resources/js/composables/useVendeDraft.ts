export interface VendeDraftPayload {
    version: 2;
    step: number;
    primaryImage: string;
    updatedAt: number;
    data: Record<string, unknown>;
}

const LEGACY_DRAFT_KEY = 'wecar:vende-draft';
const IDB_NAME = 'wecar-vende-drafts';
const IDB_STORE = 'images';
const IDB_VERSION = 1;
const DRAFT_TTL_MS = 14 * 24 * 60 * 60 * 1000;

function storageKey(userId: string | null | undefined): string {
    return userId ? `wecar:vende-draft:${userId}` : LEGACY_DRAFT_KEY;
}

function openDraftDb(): Promise<IDBDatabase | null> {
    if (typeof window === 'undefined' || !('indexedDB' in window)) {
        return Promise.resolve(null);
    }

    return new Promise((resolve) => {
        try {
            const request = window.indexedDB.open(IDB_NAME, IDB_VERSION);
            request.onupgradeneeded = () => {
                const db = request.result;
                if (!db.objectStoreNames.contains(IDB_STORE)) {
                    db.createObjectStore(IDB_STORE);
                }
            };
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => resolve(null);
        } catch {
            resolve(null);
        }
    });
}

export function readVendeDraft(userId: string | null | undefined): VendeDraftPayload | null {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const key = storageKey(userId);
        const raw = window.localStorage.getItem(key) ?? (userId ? window.localStorage.getItem(LEGACY_DRAFT_KEY) : null);

        if (!raw) {
            return null;
        }

        const parsed = JSON.parse(raw) as Partial<VendeDraftPayload> & Record<string, unknown>;

        if (parsed && parsed.version === 2 && parsed.data && typeof parsed.data === 'object') {
            if (typeof parsed.updatedAt === 'number' && Date.now() - parsed.updatedAt > DRAFT_TTL_MS) {
                void clearVendeDraft(userId);
                return null;
            }

            return {
                version: 2,
                step: typeof parsed.step === 'number' ? parsed.step : 1,
                primaryImage: typeof parsed.primaryImage === 'string' ? parsed.primaryImage : '',
                updatedAt: typeof parsed.updatedAt === 'number' ? parsed.updatedAt : Date.now(),
                data: parsed.data as Record<string, unknown>,
            };
        }

        // Migración de formato antiguo plano (v1).
        if (parsed && typeof parsed === 'object') {
            return {
                version: 2,
                step: 1,
                primaryImage: '',
                updatedAt: Date.now(),
                data: parsed,
            };
        }

        return null;
    } catch {
        return null;
    }
}

export function writeVendeDraft(
    userId: string | null | undefined,
    data: Record<string, unknown>,
    step: number,
    primaryImage: string,
): number | null {
    if (typeof window === 'undefined') {
        return null;
    }

    const updatedAt = Date.now();
    const payload: VendeDraftPayload = {
        version: 2,
        step,
        primaryImage,
        updatedAt,
        data,
    };

    try {
        window.localStorage.setItem(storageKey(userId), JSON.stringify(payload));
        if (userId) {
            window.localStorage.removeItem(LEGACY_DRAFT_KEY);
        }

        return updatedAt;
    } catch {
        return null;
    }
}

export async function saveVendeDraftImages(userId: string | null | undefined, files: File[]): Promise<void> {
    const db = await openDraftDb();
    if (!db) {
        return;
    }

    const key = storageKey(userId);

    await new Promise<void>((resolve) => {
        try {
            const tx = db.transaction(IDB_STORE, 'readwrite');
            const store = tx.objectStore(IDB_STORE);

            if (files.length === 0) {
                store.delete(key);
            } else {
                store.put(
                    files.map((file) => ({
                        name: file.name,
                        type: file.type,
                        lastModified: file.lastModified,
                        blob: file,
                    })),
                    key,
                );
            }

            tx.oncomplete = () => resolve();
            tx.onerror = () => resolve();
        } catch {
            resolve();
        }
    });
}

export async function readVendeDraftImages(userId: string | null | undefined): Promise<File[]> {
    const db = await openDraftDb();
    if (!db) {
        return [];
    }

    const key = storageKey(userId);

    return new Promise<File[]>((resolve) => {
        try {
            const tx = db.transaction(IDB_STORE, 'readonly');
            const store = tx.objectStore(IDB_STORE);
            const request = store.get(key);

            request.onsuccess = () => {
                const entries = request.result;
                if (!Array.isArray(entries)) {
                    resolve([]);
                    return;
                }

                const files = entries
                    .map((entry: { blob?: Blob; name?: string; type?: string; lastModified?: number }) => {
                        if (!(entry?.blob instanceof Blob)) {
                            return null;
                        }

                        return new File([entry.blob], entry.name || 'foto.jpg', {
                            type: entry.type || entry.blob.type || 'image/jpeg',
                            lastModified: entry.lastModified || Date.now(),
                        });
                    })
                    .filter((file): file is File => file !== null);

                resolve(files);
            };
            request.onerror = () => resolve([]);
        } catch {
            resolve([]);
        }
    });
}

export async function clearVendeDraft(userId: string | null | undefined): Promise<void> {
    if (typeof window !== 'undefined') {
        try {
            window.localStorage.removeItem(storageKey(userId));
            window.localStorage.removeItem(LEGACY_DRAFT_KEY);
        } catch {
            // Sin acceso a almacenamiento local.
        }
    }

    await saveVendeDraftImages(userId, []);
}
