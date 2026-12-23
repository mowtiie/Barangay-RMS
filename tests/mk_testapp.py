import shutil, os

here = os.path.dirname(os.path.abspath(__file__))
src = os.path.abspath(os.path.join(here, '..'))      # the repository
dst = os.path.join(here, 'testapp')
if os.path.exists(dst):
    shutil.rmtree(dst)


def ign(d, names):
    out = []
    for n in names:
        p = os.path.join(d, n).replace(chr(92), '/')
        if n in ('.git', '.env', 'accounts.local.php'):
            out.append(n)
        if p == src.replace(chr(92), '/') + '/tests' or p.endswith('/docs/thesis'):
            out.append(n)
    return out


shutil.copytree(src, dst, ignore=ign)
print(sorted(os.listdir(dst)))
