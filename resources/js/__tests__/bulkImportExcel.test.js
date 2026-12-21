import { describe, expect, it } from 'vitest';
import ExcelJS from 'exceljs';
import { parseWorkbookToMatrix } from '../Pages/Contacts/bulkImportExcel';

async function buildWorkbookBuffer(rows) {
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Contacts');
    rows.forEach((row) => ws.addRow(row));
    return wb.xlsx.writeBuffer();
}

describe('parseWorkbookToMatrix', () => {
    const tags = [{ id: 1, name: 'VIP' }];
    const segments = [{ id: 2, name: 'Cairo' }];

    it('parses English parenthetical headers accurately', async () => {
        const buf = await buildWorkbookBuffer([
            ['Name', 'Phone (E.164, country code required)', 'Contact list (tag name, optional)', 'Segment (static segment name, optional)'],
            ['Dr. Mohamed Hamed', '01019396460', 'VIP', 'Cairo'],
        ]);

        const matrix = await parseWorkbookToMatrix(buf, tags, segments);
        expect(matrix).toEqual([['Dr. Mohamed Hamed', '01019396460', 'VIP', 'Cairo']]);
    });

    it('parses Arabic headers without colliding on column 0', async () => {
        const buf = await buildWorkbookBuffer([
            ['الاسم', 'رقم الهاتف', 'القائمة', 'الشريحة'],
            ['أحمد علي', '01150989566', 'VIP', 'Cairo'],
        ]);

        const matrix = await parseWorkbookToMatrix(buf, tags, segments);
        expect(matrix).toEqual([['أحمد علي', '01150989566', 'VIP', 'Cairo']]);
    });

    it('ignores blank or punctuation-only leading columns', async () => {
        const buf = await buildWorkbookBuffer([
            ['', '---', 'Name', 'Phone (E.164)'],
            ['ignored', 'ignored', 'Sara', '01012345678'],
        ]);

        const matrix = await parseWorkbookToMatrix(buf, tags, segments);
        expect(matrix).toEqual([['Sara', '01012345678', '', '']]);
    });
});
