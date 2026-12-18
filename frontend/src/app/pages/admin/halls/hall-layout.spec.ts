import { applyTool, duplicateLabels, generate, key, renumber, resize, rowLetter, toInputs } from './hall-layout';

describe('hall-layout', () => {
  it('oznacza rzędy literami, także powyżej Z', () => {
    expect([1, 26, 27, 52].map(rowLetter)).toEqual(['A', 'Z', 'AA', 'AZ']);
  });

  it('generuje prostokąt i zamienia go na żądanie API', () => {
    const l = generate(2, 3);
    expect(toInputs(l)).toContainEqual({ rowLabel: 'B', seatNumber: 3, gridRow: 2, gridColumn: 3, zoneCode: 'normal', poolStatus: 'online' });
    expect(l.seats.size).toBe(6);
  });

  it('nie zmienia zablokowanego miejsca, a przejście i nowe miejsce działają', () => {
    const l = generate(1, 3);
    l.seats.get(key(1, 1))!.locked = true;
    expect(applyTool(l, 1, 1, 'vip')).toBe('locked');
    expect(applyTool(l, 1, 2, 'remove')).toBe('changed');
    expect(applyTool(l, 1, 2, 'add')).toBe('changed');
    expect(l.seats.get(key(1, 2))).toMatchObject({ rowLabel: 'A', seatNumber: 4 });
    expect(applyTool(l, 1, 3, 'box_office')).toBe('changed');
    expect(l.seats.get(key(1, 3))!.poolStatus).toBe('box_office');
  });

  it('przenumerowanie usuwa duplikaty i pomija puste wiersze', () => {
    const l = generate(3, 3);
    applyTool(l, 2, 1, 'remove');
    applyTool(l, 2, 2, 'remove');
    applyTool(l, 2, 3, 'remove');
    applyTool(l, 1, 2, 'remove');
    applyTool(l, 1, 2, 'add'); // A4 w środku rzędu
    l.seats.get(key(3, 1))!.rowLabel = 'A';
    expect(duplicateLabels(l)).toEqual(['A1']);
    renumber(l);
    expect(duplicateLabels(l)).toEqual([]);
    expect(l.seats.get(key(1, 2))).toMatchObject({ rowLabel: 'A', seatNumber: 2 });
    expect(l.seats.get(key(3, 3))).toMatchObject({ rowLabel: 'B', seatNumber: 3 });
  });

  it('nie zmniejsza siatki kosztem zablokowanych miejsc', () => {
    const l = generate(2, 4);
    expect(resize(l, 2, 3)?.seats.size).toBe(6);
    l.seats.get(key(2, 4))!.locked = true;
    expect(resize(l, 2, 3)).toBeNull();
  });
});
