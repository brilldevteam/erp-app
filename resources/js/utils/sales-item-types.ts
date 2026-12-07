export type SalesItemType = 'product' | 'service';

/** Which kinds of invoice and quotation a person may create. Keep in step with app/Support/SalesItemTypes.php. */
export function allowedSalesItemTypes(permissions: string[] = []): SalesItemType[] {
    const types = (['product', 'service'] as const).filter((type) => permissions.includes(`manage-${type}s`) || permissions.includes(`create-${type}s`));

    // Roles with neither (older sales roles) keep both.
    return types.length ? types : ['product', 'service'];
}
