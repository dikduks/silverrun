export function winnerColumns(count: number, digits: number): number {
    if (count <= 1) return 1;
    const columns = count <= 4 ? 2 : count <= 6 ? 3 : count <= 12 ? 4 : 5;
    return Math.min(columns, digits > 16 ? 1 : digits > 8 ? 2 : 5);
}

export function resultColumns(count: number): number {
    if (count <= 3) return count;
    return count <= 4 ? 2 : 3;
}

export function centeredColumn(index: number, count: number, columns: number): string {
    const remainder = count % columns;
    const firstInLastRow = count - remainder;
    return remainder && index === firstInLastRow ? (columns - remainder + 1) + ' / span 2' : 'span 2';
}

export function digitStop(reveal: number, gap: number, length: number, index: number, reverse: boolean): number {
    const rank = reverse ? length - index - 1 : index;
    return reveal - (length - rank - 1) * gap * 1000;
}
