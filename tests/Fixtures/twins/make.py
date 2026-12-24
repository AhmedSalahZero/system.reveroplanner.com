#!/usr/bin/env python3
"""Writes the twins fixtures: the same inputs for the PHP and the JavaScript copies of a calculation, and the answer.

The answers are worked out here, from the rule each screen describes. Nothing of the application is used.
  tests/Unit/TwinsTest.php    asks the server code
  tests/js/twins.test.js      asks the page code
Run it only to add cases:  python3 tests/Fixtures/twins/make.py
"""
import json, math, os, random
from decimal import Decimal as D, ROUND_HALF_UP

random.seed(20261223)
HERE = os.path.dirname(os.path.abspath(__file__))


def r(x, places=2):
    """Round half up, on the exact decimal number."""
    return float(D(x).quantize(D(1).scaleb(-places), ROUND_HALF_UP))


def save(name, data):
    with open(os.path.join(HERE, name + '.json'), 'w') as f:
        f.write('{\n' + ',\n'.join(json.dumps(k) + ': [\n' + ',\n'.join(json.dumps(c) for c in v) + '\n]' for k, v in data.items()) + '\n}\n')


# ── periods: months grouped by the calendar ──
def period(start, m, view):
    y, mo = map(int, start.split('-'))
    y, mo = y + (mo - 1 + m) // 12, (mo - 1 + m) % 12 + 1
    return {'monthly': f'{mo:02d}/{y}', 'quarterly': f'Q{(mo + 2) // 3} {y}', 'annual': str(y)}[view]


groups = []
for start, length in [('2026-01', 24), ('2026-11', 14), ('2027-06', 1), ('2026-12', 37), ('2028-02', 600)]:
    values = [round(random.uniform(-5e6, 5e6), 2) if random.random() > .2 else 0 for _ in range(length)]
    for view in ['monthly', 'quarterly', 'annual']:
        for how in ['sum', 'end', 'start']:
            labels, buckets = [], {}
            for m, v in enumerate(values):
                p = period(start, m, view)
                if p not in buckets:
                    labels.append(p)
                    buckets[p] = []
                buckets[p].append(v)
            pick = {'sum': lambda b: math.fsum(b), 'end': lambda b: b[-1], 'start': lambda b: b[0]}[how]
            groups.append({'start': start, 'view': view, 'how': how, 'values': values if length < 50 else None, 'months': length,
                           'seed': None if length < 50 else [7, 13, 1000], 'labels': labels, 'out': [], 'total': 0})
            c = groups[-1]
            if length >= 50:        # a long series is written as a rule: value of month m = ((m*7) % 13) * 1000
                buckets = {}
                for m in range(length):
                    buckets.setdefault(period(start, m, view), []).append(((m * 7) % 13) * 1000)
                flat = [((m * 7) % 13) * 1000 for m in range(length)]
            else:
                flat = values
            c['out'] = [round(pick(buckets[p]), 2) for p in labels]
            c['total'] = round(pick(flat), 2)
save('periods', {'group': groups})

# ── sales: how the sales are spread over the months, and how the price grows ──
weights = []
for spread in ['even', 's_curve', 'front', 'back', 'yearly']:
    for n in [1, 7, 12, 18, 36]:
        yearly = {1: [100], 7: [100], 12: [100], 18: [60, 40], 36: [50, 30, 20]}[n]
        if spread == 'yearly':
            raw = [yearly[i // 12] / min(12, n - i // 12 * 12) for i in range(n)]
        else:
            f = {'even': lambda x: 1, 's_curve': lambda x: math.sin(math.pi * x) ** 1.2 + .08, 'front': lambda x: 1.8 - 1.6 * x, 'back': lambda x: .2 + 1.6 * x}[spread]
            raw = [f((i + .5) / n) for i in range(n)]
        weights.append({'spread': spread, 'period': n, 'yearly': yearly, 'out': [round(x / math.fsum(raw), 12) for x in raw]})
weights.append({'spread': 'yearly', 'period': 4, 'yearly': [0], 'out': [.25] * 4})       # nothing typed: even
factors = [{'month': m, 'rise': p, 'every': e, 'out': round((1 + p / 100) ** (m // e), 10)}
           for p, e in [(0, 12), (10, 12), (5, 6), (2.5, 3), (-4, 12)] for m in [0, 2, 3, 11, 12, 35, 36]]
save('sales', {'weights': weights, 'factor': factors})

# ── construction: the pace of the work and the cost before contingency ──
curves = []
for curve, (a, b) in {'s_curve': (2, 2), 'front': (2, 3), 'back': (3, 2), 'even': (1, 1)}.items():
    for n in [1, 5, 12, 24]:
        raw = [((i + .5) / n) ** (a - 1) * (1 - (i + .5) / n) ** (b - 1) for i in range(n)]
        curves.append({'curve': curve, 'months': n, 'out': [round(x / math.fsum(raw), 12) for x in raw]})
costs = [{'mode': m, 'rate': rate, 'bua': bua, 'units': units, 'out': r({'per_m2': D(str(rate)) * D(str(bua)), 'per_unit': D(str(rate)) * units, 'lump_sum': D(str(rate))}[m])}
         for m in ['per_m2', 'per_unit', 'lump_sum'] for rate, bua, units in [(14500, 21840, 156), (9875.5, 3127.45, 31), (4000, 0, 0)]]
save('construction', {'curve': curves, 'cost': costs})

# ── rent of one unit: the rent typed for the unit, else the rent of a m² times its area ──
rent = []
for area, free, units, unit, sqm in [(120, 10, None, 15000, None), (120, 10, 4, None, 130), (63.25, 6, 9, None, 437.5), (90, 8, 0, 9000, 100), (90, 8, 3, 9000, 100), (75, 5, None, None, None)]:
    n = free if units is None else max(0, min(free, units))
    one = D(str(unit)) if unit else D(str(sqm or 0)) * D(str(area))
    rent.append({'area': area, 'free': free, 'units': units, 'per_unit': unit, 'per_sqm': sqm, 'out': {'units': n, 'rent': r(one), 'monthly': r(one * n)}})
save('rent', {'unit': rent})

# ── areas ──
floors, permits, splits = [], [], []
for _ in range(60):
    plot, pct = D(random.randint(20000, 900000)) / 100, D(random.choice(['35', '37.5', '40', '45', '50', '60', '62.25']))
    build, count = D(random.choice(['100', '85', '110', '92.5'])), random.randint(1, 9)
    mode, value = random.choice([('divide', '1.25'), ('divide', '1.18'), ('markup', '15'), ('markup', '22.5'), ('markup', '-12')])
    foot = D(str(r(plot * pct / 100)))
    bua = D(str(r(foot * build / 100 * count)))
    floors.append({'plot': float(plot), 'percent': float(pct), 'build': float(build), 'count': count, 'mode': mode, 'value': float(value),
                   'out': {'footprint': float(foot), 'bua': float(bua), 'saleable': r(bua / D(value)) if mode == 'divide' else r(bua * (1 + D(value) / 100))}})
for _ in range(60):
    land, share, pct, n = D(random.randint(100000, 9000000)) / 100, D(random.choice(['100', '60', '40', '33.33', '27.5', '12.75'])), D(random.choice(['40', '37.5', '60', '55.5'])), random.randint(1, 12)
    permits.append({'land': float(land), 'share': float(share), 'percent': float(pct), 'floors': n, 'out': r(land * share / 100 * pct / 100 * n)})
for area, cost in [(12500, 85000000), (9999.99, 100000001), (4217.35, 63750250.75)]:
    for shares in [[50, 50], [33.33, 33.33, 33.34], [40, 35, 25], [14.28, 14.28, 14.28, 14.28, 14.28, 14.28, 14.32], [33.333, 33.333, 33.333], [60, 40, 0]]:
        # the last phase with a share takes what is left, so the phases add up to the land
        def parts(whole):
            out = [D(str(r(D(str(whole)) * D(str(s)) / 100))) for s in shares]
            last = max(i for i, s in enumerate(shares) if s > 0)
            out[last] = D(str(whole)) - sum(p for i, p in enumerate(out) if i != last)
            return [float(p) for p in out]
        splits.append({'area': area, 'cost': cost, 'shares': shares, 'out': [list(x) for x in zip(parts(area), parts(cost))]})
save('areas', {'floor': floors, 'permit': permits, 'split': splits})

# ── quick study ──
even = []
for start in [0, 1, 5, 6, 11, 12, 23]:
    for years in [1, 2, 3, 5, 8]:
        months = max(1, years * 12 - start)
        n = -(-months // 12)
        out = [r(D(min(12, months - y * 12)) * 100 / months, 1) for y in range(n)]
        out[-1] = round(100 - math.fsum(out[:-1]), 1)
        even.append({'start': start, 'years': years, 'out': {'months': months, 'years': n, 'sales': out}})
quick = []
for uses in [{'res': (15000, 120, 0, 85, 14000)}, {'res': (3150, 105, 0, 80, 14500), 'com': (410, 58, 512.5, 90, 21000)}, {'res': (950, 130, 0, 77.5, 9875.5), 'com': (300, 45, 0, 82, 18000), 'med': (40, 90, 0, 85, 25000)}]:
    built = {k: D(str(u[2])) if u[2] else D(str(u[0])) * 100 / D(str(u[3])) for k, u in uses.items()}
    quick.append({'uses': {k: dict(zip(['area', 'unit_size', 'built', 'eff', 'rate'], u)) for k, u in uses.items()}, 'out': {
        'units': {k: max(1, int(D(u[0]) / u[1] + D('.5'))) for k, u in uses.items()},
        'saleable': sum(u[0] for u in uses.values()), 'built': r(sum(built.values())), 'cost': r(sum(built[k] * D(str(u[4])) for k, u in uses.items()))}})
save('quick-study', {'even': even, 'numbers': quick})

# ── price cards ──
cards = []
for _ in range(40):
    cost = D(random.randint(800000, 3500000)) / 100
    mk, sl, ad, up, mg = [D(random.choice(c)) for c in (['2', '3.5', '0', '2.75'], ['3', '2.5', '0'], ['1', '4', '1.25'], ['30', '22.5', '45'], ['20', '15', '27.5'])]
    parts = [r(cost * p / 100) for p in (mk, sl, ad)]
    total = D(str(r(cost + sum(D(str(p)) for p in parts))))
    plus = r(total + D(str(r(total * up / 100))))
    for tax in ['0', '22.5']:
        before_tax = D(str(r(mg / (1 - D(tax) / 100), 4)))
        cards.append({'cost': float(cost), 'marketing': float(mk), 'sales': float(sl), 'admin': float(ad), 'markup': float(up), 'margin': float(mg), 'tax': float(tax),
                      'out': {'total': float(total), 'cost_plus': plus, 'margin_on_price': r(cost / (1 - (mk + sl + ad + before_tax) / 100))}})
save('price-card', {'card': cards})
