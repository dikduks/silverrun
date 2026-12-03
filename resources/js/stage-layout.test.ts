import { describe, expect, it } from 'vitest';
import { centeredColumn, digitStop, resultColumns, winnerColumns } from './stage-layout';

describe('tata letak panggung', () => {
    it.each([[1, 1], [2, 2], [6, 3], [12, 4], [20, 5]])('menata %i nomor dalam %i kolom', (count, columns) => {
        expect(winnerColumns(count, 4)).toBe(columns);
    });
    it('memberi ruang untuk nomor panjang', () => {
        expect(winnerColumns(8, 10)).toBe(2);
        expect(winnerColumns(4, 32)).toBe(1);
    });
    it('menata penerima tunggal dan tiga juara tanpa ruang kartu kosong', () => {
        expect(resultColumns(1)).toBe(1);
        expect(resultColumns(3)).toBe(3);
        expect(resultColumns(6)).toBe(3);
    });
    it('memusatkan baris terakhir yang belum penuh', () => {
        expect(centeredColumn(2, 3, 2)).toBe('2 / span 2');
        expect(centeredColumn(3, 5, 3)).toBe('2 / span 2');
        expect(centeredColumn(4, 5, 3)).toBe('span 2');
    });
});

describe('durasi reel', () => {
    it('mengurutkan penghentian sesuai arah dan menjaga akhir yang sama', () => {
        expect(Array.from({ length: 4 }, (_, i) => digitStop(7000, 1, 4, i, false))).toEqual([4000, 5000, 6000, 7000]);
        expect(Array.from({ length: 4 }, (_, i) => digitStop(7000, 1, 4, i, true))).toEqual([7000, 6000, 5000, 4000]);
    });
    it('berhenti bersamaan untuk jeda nol', () => {
        expect(digitStop(7000, 0, 32, 0, true)).toBe(7000);
    });
});
