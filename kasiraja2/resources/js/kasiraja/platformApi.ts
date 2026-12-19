import { apiFetch } from './http';
export async function platformRequest(path: string, method = 'GET', body?: object) {
    const response = await apiFetch('/api/v1/platform/' + path, { method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' }, body: body ? JSON.stringify(body) : undefined });
    const data = await response.json().catch(() => ({ message: 'Sesi atau koneksi bermasalah. Muat ulang dan coba lagi.' }));
    if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Permintaan gagal. Coba lagi.');
    return data;
}
