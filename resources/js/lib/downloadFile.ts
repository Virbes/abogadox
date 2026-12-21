function filenameFromDisposition(
    header: string | null,
    fallback: string,
): string {
    if (!header) {
        return fallback;
    }

    const utfMatch = header.match(/filename\*=UTF-8''([^;]+)/i);

    if (utfMatch?.[1]) {
        return decodeURIComponent(utfMatch[1]);
    }

    const plainMatch = header.match(/filename="?([^"]+)"?/i);

    return plainMatch?.[1] ?? fallback;
}

export async function downloadFromUrl(
    url: string,
    fallbackFilename: string,
): Promise<void> {
    const response = await fetch(url, {
        credentials: 'same-origin',
    });
    const contentType = response.headers.get('Content-Type') ?? '';

    if (!response.ok || contentType.includes('text/html')) {
        throw new Error('download failed');
    }

    const blob = await response.blob();
    const filename = filenameFromDisposition(
        response.headers.get('Content-Disposition'),
        fallbackFilename,
    );
    const objectUrl = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = objectUrl;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(objectUrl);
}
