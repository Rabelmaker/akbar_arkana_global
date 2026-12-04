export function separators(locale: string) { return locale.startsWith('en') ? { group: ',', decimal: '.' } : { group: '.', decimal: ',' }; }
export function localNumber(value: string | number | null | undefined, precision: number, locale: string, editing = false): string {
    if (value === null || value === undefined || value === '') return '';
    const { group, decimal } = separators(locale);
    const raw = String(value), negative = raw.startsWith('-'), parts = raw.replace(/^-/, '').split('.');
    let fraction = (parts[1] ?? '').slice(0, precision);
    if (!editing) { fraction = fraction.replace(/0+$/, ''); if (precision === 2 && fraction) fraction = fraction.padEnd(2, '0'); }
    return (negative ? '-' : '') + (parts[0] || '0').replace(/\B(?=(\d{3})+(?!\d))/g, group) + (precision && (fraction || editing && raw.includes('.')) ? decimal + fraction : '');
}
export function canonicalNumber(input: string, locale: string): string | null {
    const { group, decimal } = separators(locale);
    const raw = input.replace(/Rp|IDR/gi, '').replace(/\s/g, '').split(group).join('').split(decimal).join('.');
    return /^-?(?:\d+(?:\.\d*)?|\.\d*)?$/.test(raw) ? raw : null;
}
