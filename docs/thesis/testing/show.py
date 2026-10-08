import json,sys
d=json.load(open('results.json'))
for m,rows in d.items():
    if len(sys.argv)>1 and m not in sys.argv[1:]: continue
    print(m)
    for r in rows: print('   %-42s n=%-3d pass=%-3d fail=%-3d %s'%(r['f'][:42],r['n'],r['p'],r['x'],r['notes'][:90]))
