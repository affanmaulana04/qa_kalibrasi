from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
from lxml import etree
from PIL import Image
from docx import Document
import re,json
root=Path(__file__).parent
out=root.parent/'Laporan_Akhir_KKN_Affan_Maulana_dengan_Logbook.docx'
pages=json.loads((root/'bookmark_pages.json').read_text(encoding='utf-8-sig'))
with ZipFile(out) as z:parts={n:z.read(n) for n in z.namelist()}
ns={'w':'http://schemas.openxmlformats.org/wordprocessingml/2006/main'}
xml=etree.fromstring(parts['word/document.xml']);count=0
for instr in xml.xpath('//w:instrText',namespaces=ns):
    text=(instr.text or '').strip()
    if not text.startswith('PAGEREF '):continue
    key=text.split()[1];assert key in pages,key
    cur=instr.getparent().getnext();seen=False
    while cur is not None:
        sep=cur.find('w:fldChar',ns)
        if sep is not None:
            kind=sep.get('{'+ns['w']+'}fldCharType')
            if kind=='end':break
            if kind=='separate':seen=True
        elif seen:
            nodes=cur.findall('w:t',ns)
            if nodes:nodes[0].text=str(pages[key]);count+=1;break
        cur=cur.getnext()
parts['word/document.xml']=etree.tostring(xml,xml_declaration=True,encoding='UTF-8',standalone=True)
with ZipFile(out,'w',ZIP_DEFLATED) as z:
    for n,data in parts.items():z.writestr(n,data)
doc=Document(out)
text='\n'.join(p.text for p in doc.paragraphs)+'\n'+'\n'.join(c.text for t in doc.tables for r in t.rows for c in r.cells)
assert not re.search(r'kelompok|\btim\b|\banggota\b',text,re.I)
assert text.count('(lampiran screenshot page ')==12
assert '[Uraian kegiatan]' not in text
diary=next(t for t in doc.tables if len(t.rows)==51 and len(t.columns)==9)
source=Document('C:/Users/affan/OneDrive/ドキュメント/MAGANGKKN/Logbook - KKN.docx')
assert all(diary.rows[i].cells[1].text==source.tables[3].rows[i].cells[1].text for i in range(1,51))
assert sum(int(re.search(r'\d+',row.cells[3].text).group()) for row in diary.rows[1:])==400
with ZipFile(root.parent/'Laporan_Akhir_KKN_Affan_Maulana.docx') as z:
    assert all(z.read(n)==parts[n] for n in z.namelist() if n!='word/document.xml')
render=root/'render_v2'
for start in range(1,35,2):
    ims=[Image.open(render/f'page-{i}.png').convert('RGB') for i in range(start,min(start+2,35))]
    sheet=Image.new('RGB',(sum(im.width for im in ims),max(im.height for im in ims)),'white');x=0
    for im in ims:sheet.paste(im,(x,0));x+=im.width
    sheet.save(render/f'pair-{start}.png')
print('PASS: 50 dates retained, 400 hours, no group/team/member terms, 12 screenshot slots,',count,'cached page references updated.')
print('Output:',out,'Bytes:',out.stat().st_size)
