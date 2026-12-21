# Image Format Cache Compatibility

ISTODATA Kit 3.0.7. Προεπιλογή OFF. Η ένδειξη στην καρτέλα Φιλοξενία αφορά αρχεία και ρυθμίσεις στον origin. Δεν πιστοποιεί ότι ο web server εφαρμόζει τις οδηγίες ή ότι υπάρχει Cloudflare HIT.

## Έλεγχος πρόσβασης στα αρχεία (3.0.7)

Ο κοινός έλεγχος των δύο adapters εξετάζει κάθε βασικό .htaccess χωριστά. Στη ρίζα, στο wp-content, στο uploads και για τον Converter στο uploads-webpc αναγνωρίζει απλούς περιορισμούς Files και FilesMatch για διακριτές καταλήξεις αρχείων όπως PHP. Δεν εκτελεί αυθαίρετες κανονικές εκφράσεις από το .htaccess. Γενικοί περιορισμοί, άγνωστη εμβέλεια άρνησης, κανόνες εικόνων, no-store και noindex εμποδίζουν την ενεργοποίηση.

Όταν η άρνηση καλύπτει και ενδιάμεση επέκταση PHP, PHTML ή PHAR, ελέγχονται τα ονόματα κάτω από τον αντίστοιχο κατάλογο. Για παράδειγμα, το photo.php.jpg αποκλείει την ενεργοποίηση. Δεν διαβάζεται το περιεχόμενο των εικόνων. Συμβολικοί σύνδεσμοι, αδυναμία ανάγνωσης ή υπέρβαση των ορίων ανά σάρωση (100.000 καταχωρίσεις, 64 επίπεδα, 2 δευτερόλεπτα) σημαίνουν ότι ο έλεγχος δεν ολοκληρώθηκε. Μην αφαιρείτε προστασίες για να παρακάμψετε την ένδειξη.

Η απογραφή εκτελείται μόνο στον έλεγχο συμβατότητας όταν ο κανόνας καλύπτει και ενδιάμεση επέκταση. Αυτό μπορεί να συμβεί στην προβολή της Φιλοξενίας, στην ενεργοποίηση και στην αναδημιουργία κανόνων του Converter. Οι έλεγχοι πριν και μετά τις εγγραφές είναι ανεξάρτητοι. Δεν προστίθεται εργασία cron ή σάρωση σε κάθε αίτημα. Η απογραφή ισχύει τη στιγμή του ελέγχου. Δεν υπάρχει συνεχής παρακολούθηση νέων αρχείων. Παραμένει απαραίτητος ο ανεξάρτητος έλεγχος υποκαταλόγων, ειδικών rewrite rules, δικαιωμάτων εφαρμογής και περιορισμών εκτός των βασικών αρχείων. Επαναλάβετε τον έλεγχο μετά από αλλαγές. Η επαναφορά OFF παραμένει διαθέσιμη ακόμη και αν προστεθεί περιορισμός μετά το ON.

## Πριν από οποιαδήποτε μετάβαση

1. Καταγράψτε ενεργά plugins, headers, σειρά Cache Rules και αρχικά .htaccess στη ρίζα, wp-content, uploads και για Converter στο uploads-webpc. Κρατήστε ασφαλές αντίγραφο εκτός webroot. Μην κάνετε παράλληλα saves, updates ή flush.
2. Μόνο δημόσιο single site παραγωγής με WordPress στη ρίζα του document root, τυπικό wp-content/uploads και ήδη γραμμένους native κανόνες σε κανονικά αναγνώσιμα και εγγράψιμα αρχεία. Ελέγξτε mod_headers, mod_rewrite, τυχόν MU φίλτρα, LSCache, υποκαταλόγους, άλλους optimizers και περιορισμούς συνεδρίας. Αποκλείστε private media, προστατευμένα downloads και δεύτερο μηχανισμό αλλαγής format. Ο αυτόματος έλεγχος δεν βλέπει κάθε εξαίρεση.
3. Βάλτε πρώτα πραγματικό **BYPASS** για όλες τις επηρεαζόμενες διαδρομές και κάντε purge των URL και των παραλλαγών τους. Ελέγξτε ότι δεν επιστρέφεται παλιό HIT. Κρατήστε το BYPASS μέχρι την επαλήθευση του origin. Αν δεν είναι ασφαλές ολόκληρο το scope, διατηρήστε private και Kit OFF.

## CompressX 0.9.40

- Μόνο LiteSpeed. Use rewrite rule, AVIF ON, WebP OFF, Remove 'Header always set Cache-Control "private"' OFF. Αποκλείστε προϋπάρχοντα WebP sidecars. Η απενεργοποίηση παραγωγής δεν τα αφαιρεί. Ελέγξτε native private και Vary Accept.
- Ως διαχειριστής ISTODATA ανοίξτε Kit → Φιλοξενία → Εικόνες και CDN, επιλέξτε ON, αποθηκεύστε και επιβεβαιώστε την εμβέλεια και τη διαδικασία Cloudflare. Το Kit προτάσσει μόνο το ISTODATA-KIT-AVIF-VARY στη ρίζα για όλα τα JPG/JPEG, PNG και AVIF του site. Ελέγξτε το block και την απόκριση πριν συνεχίσετε.
- Στη μετάβαση με το Kit block και το native private ταυτόχρονα παρατηρήθηκε διπλό Accept. Διατηρήστε BYPASS όσο συνυπάρχουν. Απαιτείται ένα μόνο Accept στην τελική ρύθμιση πριν επιτραπεί CDN caching.
- Μόνο τότε επιλέξτε χειροκίνητα Remove private ON και αποθηκεύστε στο CompressX. Επιστρέψτε στη Φιλοξενία. Η 0.9.40 αφαιρεί και το κλείσιμο του IfModule στο wp-content. Το Kit δεν διορθώνει vendor rules. Ελέγξτε για σφάλματα server και δοκιμάστε τα πραγματικά headers πριν άρετε το BYPASS.
- Για OFF, πρώτα BYPASS και purge. Επαναφέρετε Remove private OFF, αποθηκεύστε και επαληθεύστε native private και Vary. Μετά Kit OFF και αποθήκευση. Ελέγξτε ότι αφαιρέθηκε μόνο το block του Kit. Αν λείπουν τα native headers, κρατήστε το block και το BYPASS.

## Converter for Media Free 6.7.5

- Native via .htaccess, WebP, επεκτάσεις jpg/jpeg/png/webp, τυπικό uploads-webpc, χωρίς BunnyCDN, διασύνδεση Cloudflare API ή ανταγωνιστικά φίλτρα. Ελέγξτε αρχικά private, X-LiteSpeed-Cache-Control no-cache και Vary Accept.
- Kit → Φιλοξενία → Εικόνες και CDN → ON, αποθήκευση και επιβεβαίωση. Το φίλτρο webpc_htaccess_cache_control_private ισχύει για **όλο το FilesMatch του wp-content**, μαζί με εικόνες χωρίς sidecar. Ελέγξτε ότι έμεινε ένα native Accept και αφαιρέθηκαν και οι δύο απαγορεύσεις. Δεν προστίθεται δεύτερο block. Ελέγξτε τη διάρκεια browser cache των WebP που μπορεί να φθάνει ένα έτος.
- Για OFF, πρώτα BYPASS και purge. Με τον Converter ακόμη ενεργό στο ίδιο mode επιλέξτε Kit OFF και αποθηκεύστε. Το Kit αποσύρει το callback και καλεί webpc_refresh_loader. Ελέγξτε την επιστροφή private, X-LiteSpeed-Cache-Control no-cache και Vary. Ο writer του Converter ξαναγράφει τρία αρχεία μη ατομικά και μπορεί να αλλάξει κενές γραμμές γύρω από markers.

## Εξωτερικό Cloudflare Cache Rule για το μελλοντικό SOP

Ένα περιορισμένο Cache Rule με πραγματικό hostname και ρητή allowlist ελεγμένων δημόσιων αρχικών URL. Ενδεικτική έκφραση μόνο για δημόσια στατικά αρχεία

```text
(http.host eq "www.example.org" and http.request.uri.query eq "" and http.request.uri.path in {"/wp-content/uploads/public/a.jpg" "/wp-content/uploads/public/b.png"})
```

- Cache eligibility → Eligible for cache
- Vary → Default behavior → Bypass caching
- accept → Use raw header values (passthrough)
- accept-encoding → Normalize values
- Χωρίς Edge TTL, Browser TTL ή custom cache key override.

Το παράδειγμα απαιτεί κενό query, χωρίς διάκριση ανά cookie ή Authorization. Αν υπάρχει διαφοροποίηση, κρατήστε private και εξασφαλίστε ρητό BYPASS για μη επιλέξιμα αιτήματα. Η εξαίρεση από θετικό κανόνα δεν αρκεί. Το default bypass αφορά άγνωστα πεδία Vary. Αν λείπει όλο το Vary, υπάρχει κίνδυνος ανάμιξης. Το raw Accept αυξάνει τις παραλλαγές. Η επιλογή με q=0 και βάρη παραμένει ευθύνη του optimizer.

## Έλεγχος και ανάκτηση

Στον origin ελέγξτε με GET αρχεία JPG και PNG με και χωρίς sidecar, CSS background, σύγχρονο Accept, fallback και wildcard. Ελέγξτε Content-Type, υπογραφή bytes, ακριβώς ένα Accept σε όλες τις γραμμές Vary, διατήρηση των άλλων τιμών και απουσία private/no-store μόνο στα εγκεκριμένα assets. Κατόπιν ενεργοποιήστε τον περιορισμένο κανόνα, άρετε το προσωρινό BYPASS μόνο στο εγκεκριμένο scope, κάντε στοχευμένο purge και ελέγξτε MISS → HIT ανά format και με αντίστροφη σειρά στο ίδιο PoP. Επαναλάβετε μετά από regeneration, αλλαγές sidecar, permalink flush, LSCache ή update. Το CDN purge δεν καθαρίζει browser copies.

Πριν αλλάξετε optimizer, mode ή απενεργοποιήσετε το Kit ολοκληρώστε το αντίστοιχο OFF. Ελέγξτε diff και headers, κάντε ξανά purge και επαναφέρετε την προηγούμενη ασφαλή πολιτική Cloudflare. Σε αποτυχία κρατήστε BYPASS, επαναφέρετε την ίδια έκδοση, mode και δικαιώματα, αναγεννήστε native private κανόνες και ξαναδοκιμάστε OFF. Αν δεν υπάρχει ασφαλής αυτόματη αποκατάσταση, συγκρίνετε με τα αντίγραφα και αποκαταστήστε χειροκίνητα χωρίς να χαθούν νεότερες οδηγίες. Μην αφαιρείτε το τελευταίο Vary. Η διαγραφή αρχείων plugin εκτός WordPress παρακάμπτει τα lifecycle hooks. Το uninstall διατηρεί τις ρυθμίσεις του Kit και επαναλαμβάνει μόνο εκκρεμή επαναφορά.

## Τεκμηρίωση QA

Βάση σχεδιασμού οι §§13–15 της αναφοράς MyIP image-optimization-storage-dev-2026-12-19.md. Εκεί μετρήθηκαν browser, CSS και edge HIT σε απομονωμένα fixtures. Η νέα ενσωμάτωση ελέγχθηκε τοπικά σε Linux με PHP 8.3, τους αυθεντικούς writers, WordPress hooks και save_mod_rewrite_rules με συνθετικά options, paths, WP_Rewrite και locale. Εκτέλεση ως μη προνομιούχος χρήστης με `php tests/image-format-cache.php /path/to/fixture-deps`. Ο φάκελος περιέχει τους αποσυμπιεσμένους καταλόγους compressx και webp-converter-for-media, το wp-admin/includes/misc.php και τα wp-includes/plugin.php, class-wp-hook.php και class-wp-filter-sentinel.php στο πάνω επίπεδο. Δεν περιλαμβάνονται τρίτα πακέτα στο Kit.

### Έλεγχοι 19–20/12/2026

Στη Φιλοξενία → Εικόνες και CDN οι οδηγίες παράγουν το φίλτρο τοπικά για όλα τα JPG, JPEG και PNG των uploads από προεπιλογή ή για συγκεκριμένες δημόσιες εικόνες. Η επιλογή επηρεάζει μόνο την έκφραση του Cloudflare. Η εμβέλεια των κανόνων στον server παραμένει ευρύτερη. Η ενεργοποίηση είναι προαιρετική. Χωρίς optimizer επιτρέπεται η επαναφορά υπάρχουσας ρύθμισης.

Με jsdom 24 και PHP στο PATH εκτελέστε node tests/image-cache-guide.cjs για την έκφραση, επιβεβαίωση, αντιγραφή και εναλλακτική επιλογή κειμένου. Τα tests/settings-navigation.php και tests/settings-save.php καλύπτουν τη Φιλοξενία. Για την ουρά υπολογισμού χώρου δείτε [storage-queue.md](storage-queue.md).

Σε απομονωμένο WordPress 7.2 με PHP 8.4 ελέγχθηκαν οι δύο διαδρομές ενεργοποίησης, η επαναφορά, η συνύπαρξη με την ουρά αποθήκευσης και οι πραγματικές αποκρίσεις LiteSpeed. Σε χωριστό προσωρινό pilot στο Cloudflare ATH ελέγχθηκαν έξι στατικά URL με δύο διαφορετικά Accept. Και οι 24 αποκρίσεις είχαν σωστό περιεχόμενο με δύο MISS και δύο HIT ανά URL. Το CompressX παρέδωσε AVIF και ο Converter WebP, με αρχικά JPEG ή PNG ως fallback. Χωρίς παράγωγο αρχείο επιστράφηκε JPEG και στις δύο περιπτώσεις. Ο Chrome φόρτωσε εικόνες και CSS backgrounds. Ο προσωρινός κανόνας και τα δοκιμαστικά αρχεία αφαιρέθηκαν.

Στο προστατευμένο dev η λειτουργία παρέμεινε OFF. Στο τελικό wp-admin ελέγχθηκαν η ανενεργή επιλογή χωρίς optimizer, η ένδειξη, η σειρά ενοτήτων και τρεις αντιγραφές με κλικ. Το Cloudflare Expression Builder αναγνώρισε και τις δύο εκφράσεις χωρίς εφαρμογή. Απαιτείται αυτοτελής έλεγχος σε κάθε δημόσιο ιστότοπο.

### Τοπικό QA εμβέλειας · 21/12/2026

Στην επίσημη 3.0.6 αναπαράχθηκε απόρριψη στην κατάσταση και στην ενεργοποίηση και των δύο adapters. Η δοκιμή με το νέο πακέτο σε Linux, PHP 8.3, τους πραγματικούς writers και το απομονωμένο WordPress fixture πέρασε και τους 169 ελέγχους του tests/image-format-cache.php. Περιλαμβάνει τα δύο πραγματικά blocks του pilot, 4.421 συνθετικά ονόματα ανά adapter, αποκλεισμό προστατευμένων εικόνων και ασαφών κανόνων, διατήρηση των οδηγιών κατά το OFF και επαναφορά private κατά την αναδημιουργία κανόνων του Converter. Η δοκιμή δεν πιστοποιεί την τρέχουσα κατάσταση συγκεκριμένου server ή CDN.
