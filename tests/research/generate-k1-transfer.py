from decimal import Decimal, localcontext
from pathlib import Path
import random, sys, struct
r=random.Random(20261225)
tokens={"0","-0","-1e-100","1e-100","1.0000000596046447753906250000000001","-1.0000000596046447753906250000000001"}
with localcontext() as c:
    c.prec=180
    while len(tokens)<2000:
        a=r.randint(1,0x5a7ffffe)
        lo=Decimal.from_float(struct.unpack('<f',struct.pack('<I',a))[0])
        hi=Decimal.from_float(struct.unpack('<f',struct.pack('<I',a+1))[0])
        mid=(lo+hi)/2
        perturb=(hi-lo)*Decimal("1e-35")
        for v in [mid,mid-perturb,mid+perturb,-mid,-mid-perturb,-mid+perturb]:
            tokens.add(str(v))
Path(sys.argv[1]).write_text("\n".join(sorted(tokens))+"\n")
