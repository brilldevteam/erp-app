type AddressLike = {
    name?: string | null;
    address_line_1?: string | null;
    city?: string | null;
    state?: string | null;
    zip_code?: string | null;
} | null | undefined;

const clean = (value: unknown): string => (value ?? '').toString().trim();

/**
 * The lines of a saved address (name, street, "city, state zip"), leaving out empty parts,
 * so a blank address gives no lines instead of a lone ",".
 */
export function addressLines(address: AddressLike): string[] {
    if (!address || typeof address !== 'object') {
        return [];
    }

    const place = [clean(address.city), clean(address.state)].filter(Boolean).join(', ');
    const cityLine = [place, clean(address.zip_code)].filter(Boolean).join(' ');

    return [clean(address.name), clean(address.address_line_1), cityLine].filter(Boolean);
}
