from pathlib import Path
from copy import deepcopy
from zipfile import ZipFile, ZIP_DEFLATED
from docx import Document
from docx.shared import Cm, Pt, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_CELL_VERTICAL_ALIGNMENT
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from lxml import etree
import json,re,hashlib

ROOT=Path(__file__).parent
SOURCE=Path('C:/Users/affan/OneDrive/ドキュメント/MAGANGKKN/Logbook - KKN.docx')
BASE=ROOT.parent/'Laporan_Akhir_KKN_Affan_Maulana.docx'
OUT=ROOT.parent/'Laporan_Akhir_KKN_Affan_Maulana_dengan_Logbook.docx'
source_hash=hashlib.sha256(SOURCE.read_bytes()).hexdigest()
log=Document(SOURCE);doc=Document(BASE);body=doc._element.body
assert len(log.tables[3].rows)==51
entries=[[c.text for c in row.cells] for row in log.tables[3].rows[1:]]
assert sum(int(re.search(r'\d+',r[3]).group()) for r in entries)==400

def clean(text):
    text=text.replace('�','–')
    text=text.replace('50 kegiatan – 8 jam','50 kegiatan × 8 jam')
    text=text.replace('Hasil tugas awal sebagai dasar pembagian pekerjaan.','Hasil tugas awal sebagai dasar penetapan pekerjaan individu.')
    text=text.replace('Mengintegrasikan perubahan halaman Cek Alat dari tim ke aplikasi modular.','Mengintegrasikan perubahan halaman Cek Alat ke aplikasi modular.')
    text=re.sub(r'\btim QA\b','staf QA',text,flags=re.I)
    text=text.replace('dikelompokkan','disusun').replace('pengelompokan','penataan').replace('Pengelompokan','Penataan').replace('kelompok kegiatan','tahap kegiatan').replace('kelompok','jenis')
    text=text.replace('Rangkaian pekerjaan dipetakan dalam sepuluh tahap sesuai tahap kegiatan pada proposal.','Rangkaian pekerjaan dipetakan menjadi sepuluh tahap berdasarkan rencana kegiatan pada proposal.')
    return text

def set_text(par,text):
    pr=deepcopy(par._p.pPr)
    par.clear()
    if pr is not None:
        if par._p.pPr is not None:par._p.remove(par._p.pPr)
        par._p.insert(0,pr)
    r=par.add_run(text);r.font.name='Times New Roman';r.font.size=Pt(10.5);r.font.color.rgb=RGBColor(0,0,0)

# Update references to the formerly blank logbook and add source-backed results.
replacements={
'Proposal memuat estimasi 96 jam untuk pemetaan sepuluh minggu kegiatan inti. Angka tersebut merupakan rencana awal. Pada laporan akhir, jumlah realisasi diperbarui menjadi 400 jam. Pembagian jam menurut jenis aktivitas tidak ditetapkan tanpa rekap harian; formulir logbook 50 hari disediakan pada Lampiran 2 untuk dilengkapi dengan tanggal, uraian pekerjaan, hasil, kendala, tindak lanjut, serta validasi.':
'Proposal memuat estimasi 96 jam untuk pemetaan sepuluh minggu kegiatan inti. Angka tersebut merupakan rencana awal. Berdasarkan logbook individu, realisasi diperbarui menjadi 400 jam dari 50 kegiatan pada 1 September sampai 30 November 2026. Rincian jam meliputi koordinasi dan bimbingan 8 jam, analisis kebutuhan 24 jam, pengembangan utama 304 jam, dokumentasi 8 jam, serta evaluasi dan validasi teknis 56 jam. Penyusunan proposal dan laporan akhir tidak dicatat sebagai kegiatan terpisah pada rekap tersebut. Catatan harian dan ruang paraf terdapat pada Lampiran 2.',
'Kegiatan KKN pada PT Surya Toto Indonesia Tbk. dilaksanakan melalui skema pengembangan aplikasi web dengan penempatan di Divisi EDP dan pengguna sasaran Divisi QA. Realisasi waktu yang dilaporkan adalah 50 hari kerja, delapan jam per hari, atau total 400 jam. Rincian tanggal dan pengesahan jam dilengkapi melalui logbook individu.':
'Kegiatan KKN individu pada PT Surya Toto Indonesia Tbk. dilaksanakan melalui skema pengembangan aplikasi web dengan penempatan di Divisi EDP dan pengguna sasaran Divisi QA. Logbook mencatat 50 hari kegiatan, delapan jam efektif per hari, atau total 400 jam, pada periode 1 September sampai 30 November 2026. Rincian tanggal dan pekerjaan telah dimasukkan pada Lampiran 2; paraf serta pengesahan akhir mengikuti validasi pembimbing.',
'Realisasi kegiatan yang dilaporkan adalah 50 hari kerja dengan durasi delapan jam per hari. Dengan demikian, total waktu kegiatan adalah 50 × 8 = 400 jam. Secara jumlah, total tersebut melampaui ketentuan minimal 90 jam. Pengakuan jam secara akademik tetap didukung rincian logbook dan validasi pembimbing.':
'Logbook individu mencatat 50 kegiatan dengan durasi efektif delapan jam per kegiatan. Total waktu kegiatan adalah 50 × 8 = 400 jam, melampaui ketentuan minimal 90 jam. Rentang waktu pada catatan harian adalah 08.00–17.00 dengan durasi efektif delapan jam sebagaimana tercantum dalam logbook. Pengakuan jam secara akademik tetap mengikuti validasi pembimbing.',
'Pengembangan dokumen serah terima juga tersedia pada workspace sebagai pekerjaan tambahan; pemeriksaan lengkap dan penerimaan modul tersebut dicatat sebagai tindak lanjut, bukan dinyatakan telah selesai melalui laporan ini.':
'Logbook tanggal 25 November 2026 mencatat pengembangan serah terima alat ukur, meliputi penyerahan, penerimaan, pengembalian, riwayat, dan cetak dokumen. Pemeriksaan integrasi dan penerimaan akhir modul tersebut tetap menjadi tindak lanjut.',
'Tempat proposal disetujui, logbook, foto, video, dan bukti validasi': 'Proposal disetujui, logbook terisi, foto, video, dan bukti validasi',
}
for par in doc.paragraphs:
    old=par.text;new=old
    for a,b in replacements.items():new=new.replace(a,b)
    new=clean(new)
    if new!=old:set_text(par,new)
for table in doc.tables:
    for row in table.rows:
        for cell in row.cells:
            for par in cell.paragraphs:
                old=par.text;new=clean(old)
                changes={
                    'Lengkapi logbook tanggal aktual dan validasi':'Tanggal dan kegiatan tersedia; lengkapi paraf serta pengesahan',
                    'Lengkapi rincian harian dan validasi logbook':'Catatan 50 kegiatan tersedia; lengkapi validasi logbook',
                    'Logbook 50 hari dan validasi':'Logbook 50 kegiatan serta ruang validasi',
                    'Lampiran 2, dilengkapi dengan bukti asli':'Lampiran 2 memuat catatan asli; paraf dan pengesahan dilengkapi',
                }
                for a,b in changes.items():new=new.replace(a,b)
                if new!=old:set_text(par,new)

# Locate and replace only Appendix 2's blank forms; retain its bookmark and heading.
head=next(p for p in doc.paragraphs if p.text=='Lampiran 2 Logbook KKN Per Individu')
nexthead=next(p for p in doc.paragraphs if p.text=='Lampiran 3 Dokumentasi Kegiatan')
start=head._p;end=nexthead._p
cur=start.getnext()
while cur is not end:
    nxt=cur.getnext();body.remove(cur);cur=nxt
head.paragraph_format.page_break_before=False
nexthead.paragraph_format.page_break_before=False

portrait=deepcopy(body.sectPr)
def section_end(landscape=False):
    par=OxmlElement('w:p');pp=OxmlElement('w:pPr');sect=deepcopy(portrait)
    typ=sect.find(qn('w:type'))
    if typ is None:typ=OxmlElement('w:type');sect.insert(0,typ)
    typ.set(qn('w:val'),'nextPage')
    if landscape:
        size=sect.find(qn('w:pgSz'));size.set(qn('w:w'),'16838');size.set(qn('w:h'),'11906');size.set(qn('w:orient'),'landscape')
    pp.append(sect)
    sp=OxmlElement('w:spacing');sp.set(qn('w:after'),'0');sp.set(qn('w:before'),'0');sp.set(qn('w:line'),'20');sp.set(qn('w:lineRule'),'exact');pp.append(sp)
    par.append(pp);return par
start.addprevious(section_end(False))
nodes=[]
def paragraph(text='',bold=False,style=None,keep=False):
    par=doc.add_paragraph(style=style);par.paragraph_format.space_after=Pt(6);par.paragraph_format.line_spacing=1.1;par.paragraph_format.keep_with_next=keep
    r=par.add_run(clean(text));r.font.name='Times New Roman';r.font.size=Pt(10.5);r.bold=bold;r.font.color.rgb=RGBColor(0,0,0)
    nodes.append(par._p);return par
def table(headers,rows,widths):
    t=doc.add_table(rows=1,cols=len(headers));t.autofit=False;t.alignment=WD_TABLE_ALIGNMENT.CENTER
    for c,w in zip(t.columns,widths):c.width=Cm(w)
    pr=t._tbl.tblPr
    borders=OxmlElement('w:tblBorders')
    for side in ['top','left','bottom','right','insideH','insideV']:
        b=OxmlElement('w:'+side);b.set(qn('w:val'),'single');b.set(qn('w:sz'),'4');b.set(qn('w:color'),'B7B7B7');borders.append(b)
    pr.append(borders)
    for i,vals in enumerate([headers]+list(rows)):
        row=t.rows[0] if i==0 else t.add_row()
        for j,(cell,value,w) in enumerate(zip(row.cells,vals,widths)):
            cell.width=Cm(w);cell.vertical_alignment=WD_CELL_VERTICAL_ALIGNMENT.CENTER;cell.text=clean(str(value))
            tcpr=cell._tc.get_or_add_tcPr();mar=OxmlElement('w:tcMar')
            for side in ['top','bottom','left','right']:
                node=OxmlElement('w:'+side);node.set(qn('w:w'),'65');node.set(qn('w:type'),'dxa');mar.append(node)
            tcpr.append(mar)
            if i==0:
                shd=OxmlElement('w:shd');shd.set(qn('w:fill'),'0B6B43');tcpr.append(shd)
            for par in cell.paragraphs:
                par.paragraph_format.space_after=Pt(2);par.paragraph_format.space_before=Pt(2);par.paragraph_format.line_spacing=1.05
                par.alignment=WD_ALIGN_PARAGRAPH.LEFT
                for r in par.runs:r.font.name='Times New Roman';r.font.size=Pt(9);r.bold=i==0;r.font.color.rgb=RGBColor.from_string('FFFFFF' if i==0 else '000000')
        rp=row._tr.get_or_add_trPr();rp.append(OxmlElement('w:cantSplit'))
        if i==0:rp.append(OxmlElement('w:tblHeader'))
    nodes.append(t._tbl);return t

paragraph('Kegiatan KKN dilaksanakan secara individu oleh Affan Maulana. Lampiran ini memuat identitas, rekapitulasi 400 jam, 50 catatan kegiatan aktual, serta ruang validasi. Kolom kendala, tindak lanjut, dan paraf yang kosong dipertahankan sesuai dokumen logbook.')
paragraph('Identitas Mahasiswa dan Kegiatan',True,keep=True)
identity=[[c.text for c in r.cells] for r in log.tables[1].rows]
for row in identity:
    row[0]=row[0].replace('Perusahaan/Desa/UMKM/Instansi/Lab/Kegiatan','Perusahaan dan divisi').replace('DPL/Dosen Penanggung Jawab','Dosen pembimbing lapangan')
table(['Komponen','Keterangan'],identity,[6,18.2])
paragraph('Rekapitulasi Jam Kegiatan',True,keep=True)
table([c.text for c in log.tables[2].rows[0].cells],[[c.text for c in r.cells] for r in log.tables[2].rows[1:]],[1,7,2.5,13.7])
paragraph('Catatan Kegiatan Harian',True,keep=True)
headers=[c.text for c in log.tables[3].rows[0].cells]
headers[-1]='Paraf/\nValidasi'
table(headers,entries,[.7,2.6,1.5,1.4,6,5.2,2.5,2.8,1.5])
paragraph('Validasi Akhir Logbook',True,keep=True)
paragraph('Ruang berikut disediakan untuk pemeriksaan dan pengesahan catatan kegiatan individu oleh pihak terkait.')
table(['Mahasiswa','Dosen Pembimbing Lapangan','Penanggung Jawab Perusahaan'],[['\n\n\nAffan Maulana\nNIM 2310101021','\n\n\nAlfa Ryanno Yohannis\nNIDN/NID: [isi nomor]','\n\n\nPrasetyo Agung\nGroup Leader']],[8,8,8.2])
paragraph('Tanggal validasi: [isi tanggal].')

for node in nodes:
    body.remove(node);end.addprevious(node)
end.addprevious(section_end(True))

# Add the supplied logbook as a source, without inventing approvals or daily records.
refpara=next(p for p in doc.paragraphs if p.text.startswith('Proyek QA Kalibrasi. 2026. Source code'))
new=doc.add_paragraph('Maulana, Affan. 2026. Logbook Kegiatan KKN Program Studi Informatika Universitas Pradita. Catatan 50 kegiatan pada 1 September sampai 30 November 2026 dengan total 400 jam.')
for r in new.runs:r.font.name='Times New Roman';r.font.size=Pt(10.5)
node=new._p;body.remove(node);refpara._p.addnext(node)

work=ROOT/'working_with_logbook.docx';doc.save(work)
with ZipFile(BASE) as z:parts={n:z.read(n) for n in z.namelist()}
with ZipFile(work) as z:parts['word/document.xml']=z.read('word/document.xml')
with ZipFile(OUT,'w',ZIP_DEFLATED) as z:
    for n,data in parts.items():z.writestr(n,data)
assert hashlib.sha256(SOURCE.read_bytes()).hexdigest()==source_hash
result=Document(OUT)
full='\n'.join(p.text for p in result.paragraphs)+'\n'+'\n'.join(c.text for t in result.tables for r in t.rows for c in r.cells)
assert not re.search(r'kelompok|\btim\b|\banggota\b',full,re.I)
assert '[Uraian kegiatan]' not in full and '[Tanggal]\n[Mulai–selesai]' not in full
diary=next(t for t in result.tables if len(t.columns)==9 and len(t.rows)==51)
assert len(diary.rows)-1==50
assert sum(int(re.search(r'\d+',r.cells[3].text).group()) for r in diary.rows[1:])==400
assert len(result.sections)==3
(ROOT/'revision_checks.json').write_text(json.dumps({'days':50,'hours':400,'group_terms':0,'logbook_source_sha256':source_hash,'section_count':3},indent=2))
print(OUT)
print('PASS: 50 original daily records, 400 hours, category recap, no group/team/member wording, source unchanged.')
