#!/usr/bin/env python3
"""Lists GUI texts without a German translation and placeholder mismatches.

Texts are English in the code (vcm_t('...') in PHP). German translations live in
vcm_dict_de() in files/usr/local/pkg/vpnclientmanager_i18n.inc.
Texts passed as variables (vcm_t($x)) are not found; add them by hand.
Usage: tools/i18n_check.py   (exit code 1 if something is missing)
"""
import glob, json, os, re, subprocess, sys

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'files')
I18N = os.path.join(ROOT, 'usr/local/pkg/vpnclientmanager_i18n.inc')
php = 'function config_get_path($a,$b=null){return "";} require "%s"; echo json_encode(vcm_dict_de());' % I18N
de = json.loads(subprocess.check_output(['php', '-r', php]))

def unq(s, q):
    return s.replace('\\' + q, q).replace('\\\\', '\\')

keys = []
for f in glob.glob(ROOT + '/usr/local/pkg/*.inc') + glob.glob(ROOT + '/usr/local/www/*.php'):
    src = open(f, encoding='utf-8').read()
    keys += [unq(m.group(1), "'") for m in re.finditer(r"\bvcm_t\(\s*'((?:[^'\\]|\\.)*)'", src)]
    keys += [unq(m.group(1), '"') for m in re.finditer(r'\bvcm_t\(\s*"((?:[^"\\]|\\.)*)"', src)]

ph = lambda s: sorted(re.sub(r'\d+\$', '', x) for x in re.findall(r'%(?:\d+\$)?[sd%]', s))
bad = 0
for k in sorted(set(keys)):
    if k not in de:
        print('MISSING    ', k); bad += 1
    elif ph(k) != ph(de[k]):
        print('PLACEHOLDER', k, '=>', de[k]); bad += 1
print('%d texts, %d translations, %d problems' % (len(set(keys)), len(de), bad))
sys.exit(1 if bad else 0)
