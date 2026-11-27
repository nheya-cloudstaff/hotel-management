const peso = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 0, maximumFractionDigits: 2 });

export function formatPeso(centavos: number): string {
    return peso.format(centavos / 100);
}
