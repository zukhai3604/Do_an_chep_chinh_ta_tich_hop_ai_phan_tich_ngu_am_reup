# IPA source (ipa-dict)

| File | Accent |
|------|--------|
| `en_UK.txt` | British English |
| `en_US.txt` | General American |

Format: `word<TAB>ipa`

```bash
php artisan ipa:build --download
php artisan ipa:build
```

Output: `../en_UK.json`, `../en_US.json`

Source: [open-dict-data/ipa-dict](https://github.com/open-dict-data/ipa-dict) (MIT)
