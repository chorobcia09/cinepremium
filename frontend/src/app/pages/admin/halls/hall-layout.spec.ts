import {
  applyToCells,
  applyTool,
  cloneLayout,
  deleteLines,
  duplicateLabels,
  generate,
  insertCol,
  insertRow,
  key,
  rectKeys,
  renumber,
  resize,
  rowLabelAt,
  rowLetter,
  toInputs,
} from './hall-layout';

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

describe('hall-layout: zaznaczenie i siatka', () => {
  it('prostokąt zaznaczenia działa w obie strony', () => {
    expect(rectKeys('2:3', '1:2')).toEqual(['1:2', '1:3', '2:2', '2:3']);
  });

  it('zmienia strefę wielu miejsc i liczy pominięte zablokowane', () => {
    const l = generate(2, 3);
    l.seats.get(key(1, 1))!.locked = true;
    expect(applyToCells(l, rectKeys('1:1', '2:3'), 'vip')).toEqual({ changed: 5, locked: 1 });
    expect(l.seats.get(key(2, 3))!.zoneCode).toBe('vip');
  });

  it('dodaje miejsca od lewej z kolejnymi numerami', () => {
    const l = generate(1, 2);
    const wider = insertCol(l, 3)!;
    const widest = insertCol(wider, 4)!;
    applyToCells(widest, ['1:4', '1:3'], 'add');
    expect(widest.seats.get(key(1, 3))!.seatNumber).toBe(3);
    expect(widest.seats.get(key(1, 4))!.seatNumber).toBe(4);
  });

  it('wstawia przejście i przesuwa miejsca', () => {
    const l = insertCol(generate(2, 4), 3)!;
    expect(l.cols).toBe(5);
    expect(l.seats.has(key(1, 3))).toBe(false);
    expect(l.seats.get(key(1, 5))!.seatNumber).toBe(4);
    const r = insertRow(l, 1)!;
    expect(r.rows).toBe(3);
    expect(r.seats.get(key(2, 1))!.rowLabel).toBe('A');
  });

  it('usuwa wiersze i kolumny, ale nie te z rezerwacjami', () => {
    const l = generate(3, 4);
    const fewer = deleteLines(l, 'col', [2, 3])!;
    expect(fewer.cols).toBe(2);
    expect(fewer.seats.get(key(1, 2))!.seatNumber).toBe(4);
    expect(deleteLines(l, 'row', [1, 2, 3])).toBeNull();
    l.seats.get(key(2, 1))!.locked = true;
    expect(deleteLines(l, 'row', [2])).toBeNull();
    expect(rowLabelAt(deleteLines(l, 'row', [1])!, 1)).toBe('B');
  });

  it('kopia układu nie dzieli miejsc z oryginałem', () => {
    const l = generate(1, 1);
    const c = cloneLayout(l);
    c.seats.get(key(1, 1))!.zoneCode = 'vip';
    expect(l.seats.get(key(1, 1))!.zoneCode).toBe('normal');
  });
});
