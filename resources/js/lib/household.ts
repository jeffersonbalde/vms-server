export interface Member {
    id: number;
    uuid: string;
    name: string;
    firstName: string | null;
    sex: 'M' | 'F' | null;
    age: number | null;
    isVoter: boolean;
    status: string | null;
    affiliation: number | null;
    isLeader: boolean;
    visited: boolean;
    fatherId: number | null;
    motherId: number | null;
    spouseId: number | null;
    isPlaceholder: boolean;
    /** A relative living outside the reader's area, shown by name only. */
    outside?: boolean;
}

export type People = Map<number, Member>;

export interface ChartLayout {
    members: Member[];
    positions: Map<number, { x: number; y: number }>;
    links: { path: string; couple: boolean; arrow: boolean }[];
    hearts: { x: number; y: number }[];
    centerX: number;
    centerY: number;
    width: number;
    height: number;
}

const COLUMN_GAP = 136;
const COUPLE_GAP = 156;
const ROW_GAP = 196;

const parentsOf = (people: People, member: Member) => [member.fatherId, member.motherId].filter((id): id is number => id !== null && people.has(id));

const spousesOf = (people: People, member: Member) => (member.spouseId !== null && people.has(member.spouseId) ? [member.spouseId] : []);

const childrenOf = (people: People, id: number) => [...people.values()].filter((member) => member.fatherId === id || member.motherId === id);

/** What `id` is to `baseId`, in everyday words. */
export function relationOf(people: People, baseId: number, id: number): string {
    const base = people.get(baseId)!;
    const member = people.get(id)!;
    const word = (male: string, female: string, unknown: string) => (member.sex === 'F' ? female : member.sex === 'M' ? male : unknown);
    const baseParents = parentsOf(people, base);
    const memberParents = parentsOf(people, member);
    const hasParent = (child: number, parent: number) => parentsOf(people, people.get(child)!).includes(parent);

    if (spousesOf(people, base).includes(id)) {
        return word('Husband', 'Wife', 'Spouse');
    }

    if (baseParents.includes(id)) {
        return word('Father', 'Mother', 'Parent');
    }

    if (memberParents.includes(baseId)) {
        return word('Son', 'Daughter', 'Child');
    }

    if (baseParents.some((parent) => hasParent(parent, id))) {
        return word('Grandfather', 'Grandmother', 'Grandparent');
    }

    if (memberParents.some((parent) => hasParent(parent, baseId))) {
        return word('Grandson', 'Granddaughter', 'Grandchild');
    }

    if (memberParents.some((parent) => baseParents.includes(parent))) {
        return word('Brother', 'Sister', 'Sibling');
    }

    if (spousesOf(people, member).some((spouse) => hasParent(spouse, baseId))) {
        return word('Son-in-law', 'Daughter-in-law', 'Child-in-law');
    }

    return 'Relative';
}

const average = (values: number[]) => values.reduce((sum, value) => sum + value, 0) / values.length;

/** Places each generation on its own row, couples side by side and children under their parents. */
export function layoutHousehold(people: People, focusId: number): ChartLayout {
    const members = [...people.values()];
    const generation = new Map<number, number>([[focusId, 0]]);
    const queue = [focusId];

    while (queue.length > 0) {
        const member = people.get(queue.shift()!)!;
        const visit = (id: number, step: number) => {
            if (!generation.has(id)) {
                generation.set(id, generation.get(member.id)! + step);
                queue.push(id);
            }
        };

        spousesOf(people, member).forEach((id) => visit(id, 0));
        parentsOf(people, member).forEach((id) => visit(id, -1));
        childrenOf(people, member.id).forEach((child) => visit(child.id, 1));
    }

    const first = Math.min(...generation.values());
    const last = Math.max(...generation.values());
    const positions = new Map<number, { x: number; y: number }>();

    for (let level = first; level <= last; level++) {
        const row = members.filter((member) => generation.get(member.id) === level);
        const used = new Set<number>();
        const units: { unit: Member[]; wanted: number | null; age: number; start: number }[] = [];

        [...row]
            .sort((a, b) => (b.age ?? 0) - (a.age ?? 0))
            .forEach((member) => {
                if (used.has(member.id)) {
                    return;
                }

                used.add(member.id);
                const unit = [member];

                spousesOf(people, member).forEach((id) => {
                    if (generation.get(id) === level && !used.has(id)) {
                        used.add(id);
                        unit.push(people.get(id)!);
                    }
                });
                unit.sort((a, b) => Number(a.sex === 'F') - Number(b.sex === 'F'));

                const above = unit.flatMap((one) =>
                    parentsOf(people, one)
                        .filter((id) => positions.has(id))
                        .map((id) => positions.get(id)!.x),
                );
                units.push({ unit, wanted: above.length > 0 ? average(above) : null, age: unit[0].age ?? 0, start: 0 });
            });

        units.sort((a, b) => (a.wanted ?? 0) - (b.wanted ?? 0) || b.age - a.age);

        let right: number | null = null;

        units.forEach((item) => {
            const width = (item.unit.length - 1) * COUPLE_GAP;
            let start = (item.wanted ?? 0) - width / 2;

            if (right !== null) {
                start = item.wanted === null ? right + COLUMN_GAP + 28 : Math.max(start, right + COLUMN_GAP + 10);
            }

            item.start = start;
            right = start + width;
        });

        const anchored = units.filter((item) => item.wanted !== null);
        const shift =
            anchored.length > 0
                ? average(anchored.map((item) => item.wanted! - (item.start + ((item.unit.length - 1) * COUPLE_GAP) / 2)))
                : -(units[0].start + right!) / 2;

        units.forEach((item) =>
            item.unit.forEach((member, index) =>
                positions.set(member.id, { x: item.start + shift + index * COUPLE_GAP, y: 110 + (level - first) * ROW_GAP }),
            ),
        );
    }

    const links: ChartLayout['links'] = [];
    const hearts: ChartLayout['hearts'] = [];
    const pairs = new Set<string>();
    const families = new Map<string, { parents: number[]; children: number[] }>();

    members.forEach((member) =>
        spousesOf(people, member).forEach((id) => {
            const key = [member.id, id].sort((a, b) => a - b).join();

            if (pairs.has(key)) {
                return;
            }

            pairs.add(key);
            const [left, rightSide] = [positions.get(member.id)!, positions.get(id)!].sort((a, b) => a.x - b.x);

            if (left.y === rightSide.y) {
                links.push({ path: `M${left.x + 44} ${left.y}H${rightSide.x - 44}`, couple: true, arrow: false });
                hearts.push({ x: (left.x + rightSide.x) / 2, y: left.y });
            }
        }),
    );

    members.forEach((member) => {
        const parents = parentsOf(people, member).sort((a, b) => a - b);

        if (parents.length > 0) {
            const family = families.get(parents.join()) ?? { parents, children: [] };
            family.children.push(member.id);
            families.set(parents.join(), family);
        }
    });

    [...families.values()].forEach((family, index) => {
        const one = positions.get(family.parents[0])!;
        const two = family.parents[1] === undefined ? null : positions.get(family.parents[1])!;
        const couple =
            two !== null &&
            one.y === two.y &&
            people.get(family.parents[0])!.spouseId === family.parents[1] &&
            Math.abs(one.x - two.x) <= COUPLE_GAP + 1;
        const middle = two ? (one.x + two.x) / 2 : one.x;
        const parentY = Math.max(one.y, two ? two.y : one.y);

        if (two && !couple) {
            [one, two].forEach((parent) =>
                links.push({ path: `M${parent.x} ${parent.y + 104}V${parentY + 108}H${middle}`, couple: false, arrow: false }),
            );
        }

        family.children.forEach((id) => {
            const child = positions.get(id)!;
            const bus = child.y - 78 + (index % 3) * 8;
            const from = couple ? parentY : two ? parentY + 108 : parentY + 104;
            links.push({ path: `M${middle} ${from}V${bus}H${child.x}V${child.y - 47}`, couple: false, arrow: true });
        });
    });

    const xs = [...positions.values()].map((position) => position.x);
    const ys = [...positions.values()].map((position) => position.y);
    const left = Math.min(...xs) - 80;
    const rightEdge = Math.max(...xs) + 80;
    const top = Math.min(...ys) - 62;
    const bottom = Math.max(...ys) + 112;

    return {
        members,
        positions,
        links,
        hearts,
        centerX: (left + rightEdge) / 2,
        centerY: (top + bottom) / 2,
        width: Math.max(820, rightEdge - left),
        height: Math.max(430, bottom - top),
    };
}
