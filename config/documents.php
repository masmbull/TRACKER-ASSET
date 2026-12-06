<?php

/**
 * Document generation configuration (PRD §32, §33, §34, §35).
 */
return [

    // Document types that can be generated automatically.
    //
    // FAT is the single transfer/handover/return form: handing an asset to a
    // user, moving it between people or locations, and taking it back are the
    // same "serah terima" event with a different direction, so they share one
    // template rather than three near-identical ones. BAST is the signed legal
    // minute; the remaining types are genuinely different documents.
    'types' => ['FAT', 'BAST', 'DISPOSAL', 'REPAIR', 'JUALBELI'],

    /*
    | The signed-in operator, used to prefill the party fields on a blank FAT.
    | Auth::user() wins wherever the profile is actually filled in; these are the
    | office defaults for the fields Entra does not supply (employee id, unit,
    | legal entity).
    */
    'operator' => [
        'name' => 'SHOHIBUL ANWAR',
        'employee_id' => '20250107',
        'division' => 'IT / IT Support',
        'entity' => 'PT. MAHAKARYA SUKSES INDONESIA',
        'email' => 'shohibul.anwar@mito.co.id',
    ],

    /*
    | Numbering format per type. Tokens: {year}, {seq:N} (N-digit, zero-padded).
    | Sequences are per document type and per year, and are never reused.
    | The unique index on documents.document_number is the final safety net.
    */
    'numbering' => [
        'FAT' => 'FAT/IT-{month}-{year}/{seq:4}',
        'BAST' => 'BAST/IT-{month}-{year}/{seq:4}',
        'REPAIR' => 'AST/RPR-{month}-{year}/{seq:4}',
        'DISPOSAL' => 'AST/DSP-{month}-{year}/{seq:4}',
        'JUALBELI' => 'AST/JB-{month}-{year}/{seq:4}',
    ],

    /*
    | Acceptance checklists, keyed by document type.
    |
    | Keyed rather than one flat `fat_checklist`, because only some document types
    | have one. The form used to render the FAT checklist for every type -
    | including BAST and TRANSFER, which do not have it - and a section headed
    | "Checklist FAT" on a transfer document is worse than no section at all. An
    | empty list means the section is not rendered and nothing is stored.
    */
    'checklists' => [
        'FAT' => [
            'Perangkat menyala dan boot normal',
            'Kondisi fisik baik, tidak ada kerusakan',
            'Port fisik (USB/HDMI/LAN) berfungsi',
            'Baterai & charger berfungsi (jika ada)',
            'Processor/RAM/Storage sesuai data terdaftar',
            'OS terinstal dan berjalan normal',
            'Aksesoris lengkap sesuai catatan serah terima',
        ],
        'REPAIR' => [
            'User telah mencadangkan data sebelum perbaikan',
            'Keluhan/permasalahan dicatat lengkap',
            'Diagnosa awal dilakukan',
            'Perangkat diterima oleh IT',
            'Perbaikan selesai / status akhir dicatat',
            'Perangkat dikembalikan ke user',
        ],
        'DISPOSAL' => [
            'Nilai buku dan alasan pemusnahan tercantum',
            'Persetujuan atasan diperoleh',
            'Data dihapus permanen / perangkat dihapus aman',
            'Aset dihapus dari register',
            'Bukti pemusnahan/penjualan dilampirkan',
        ],
        'JUALBELI' => [],
    ],

    /*
    | Wording that legitimately differs per document type. Anything not listed
    | falls back to the FAT copy, which is the handover it was written for.
    |
    | Dates are the clearest case: a return is not a "serah terima" and an
    | assignment is not a "transfer", and these labels are carried verbatim onto
    | a document people sign.
    */
    'copy' => [
        'FAT' => [
            'handover_date' => 'Tanggal Serah Terima',
            'received_date' => 'Tanggal Diterima',
            // The clause is written from the operator's point of view: the
            // obligations of the person handing over differ from the person
            // receiving. `statement` stays as the sender fallback.
            'statement' => 'Dengan ini penyerah menyatakan bahwa aset yang tercantum dalam berita acara ini diserahkan kepada penerima dalam kondisi baik dan lengkap sesuai daftar yang tercantum. Sejak saat penyerahan, tanggung jawab atas penggunaan, pemeliharaan, dan keamanan aset sepenuhnya beralih kepada penerima. Penerima berkewajiban menggunakan aset tersebut untuk keperluan pekerjaan dan mengembalikannya dalam kondisi baik kepada penyerah apabila aset tidak lagi digunakan.',
            'statement_sender' => 'Dengan ini penyerah menyatakan bahwa aset yang tercantum dalam berita acara ini diserahkan kepada penerima dalam kondisi baik dan lengkap sesuai daftar yang tercantum. Sejak saat penyerahan, tanggung jawab atas penggunaan, pemeliharaan, dan keamanan aset sepenuhnya beralih kepada penerima. Penerima berkewajiban menggunakan aset tersebut untuk keperluan pekerjaan dan mengembalikannya dalam kondisi baik kepada penyerah apabila aset tidak lagi digunakan.',
            'statement_receiver' => 'Dengan ini penerima menyatakan telah menerima aset yang tercantum dalam berita acara ini dalam kondisi baik dan lengkap sesuai daftar yang tercantum. Sejak saat penyerahan, penerima bertanggung jawab menjaga keutuhan, keamanan, dan penggunaan aset tersebut semata-mata untuk keperluan pekerjaan, serta wajib mengembalikannya dalam kondisi baik kepada penyerah apabila aset tidak lagi digunakan.',
        ],
        'BAST' => [
            'handover_date' => 'Tanggal Serah Terima',
            'received_date' => 'Tanggal Diterima',
            'statement' => 'Dengan ini, penyerah menyerahkan aset yang tercantum dalam berita acara ini kepada penerima dan menyatakan bahwa daftar aset beserta kondisinya telah diperiksa bersama. Penerima menyatakan telah menerima aset tersebut dan akan menggunakannya untuk keperluan resmi serta mengembalikannya sesuai dengan ketentuan yang berlaku.',
            'statement_sender' => 'Dengan ini, penyerah menyerahkan aset yang tercantum dalam berita acara ini kepada penerima dan menyatakan bahwa daftar aset beserta kondisinya telah diperiksa bersama. Penerima menyatakan telah menerima aset tersebut dan akan menggunakannya untuk keperluan resmi serta mengembalikannya sesuai dengan ketentuan yang berlaku.',
            'statement_receiver' => 'Dengan ini, penerima menyatakan telah menerima aset dari pihak penyerah setelah pemeriksaan bersama atas daftar dan kondisinya. Penerima berkewajiban menggunakan aset tersebut semata-mata untuk keperluan pekerjaan, memeliharanya dengan baik, dan mengembalikannya dalam kondisi baik apabila aset tidak lagi digunakan atau sesuai ketentuan yang berlaku.',
        ],
        'REPAIR' => [
            'handover_date' => 'Tanggal Penyerahan ke IT',
            'received_date' => 'Tanggal Pengembalian',
            'statement' => 'Dengan ini, user menyerahkan perangkat yang tercantum kepada Tim IT untuk didiagnosa dan diperbaiki. User menyatakan telah mencadangkan semua data penting sebelum penyerahan dan memahami bahwa Tim IT tidak bertanggung jawab atas kehilangan data yang tidak dicadangkan sebelumnya.',
            'statement_sender' => 'Dengan ini, user menyerahkan perangkat yang tercantum kepada Tim IT untuk didiagnosa dan diperbaiki. User menyatakan telah mencadangkan semua data penting sebelum penyerahan dan memahami bahwa Tim IT tidak bertanggung jawab atas kehilangan data yang tidak dicadangkan sebelumnya.',
            'statement_receiver' => 'Dengan ini, Tim IT menyatakan telah menerima perangkat dari user untuk didiagnosa dan diperbaiki. Pemeriksaan dan perbaikan dilakukan dengan mengutamakan keamanan data, dan perangkat akan dikembalikan kepada user setelah kondisinya dinyatakan layak digunakan.',
        ],
        'DISPOSAL' => [
            'handover_date' => 'Tanggal Pemusnahan',
            'received_date' => 'Tanggal Pencatatan',
            'statement' => 'Dengan ini, penyerah menyatakan bahwa aset yang tercantum dalam berita acara ini tidak dapat digunakan lagi dan mengusulkannya untuk dihapus dari register aset setelah data dihapus permanen dan persetujuan atas aset telah diperoleh dari pihak berwenang.',
            'statement_sender' => 'Dengan ini, penyerah menyatakan bahwa aset yang tercantum dalam berita acara ini tidak dapat digunakan lagi dan mengusulkannya untuk dihapus dari register aset setelah data dihapus permanen dan persetujuan atas aset telah diperoleh dari pihak berwenang.',
            'statement_receiver' => 'Dengan ini, penerima menyatakan telah menerima aset untuk dicatat penghapusannya dari register. Penghapusan data dilakukan secara permanen dan persetujuan telah diperoleh sesuai dengan ketentuan yang berlaku.',
        ],
        'JUALBELI' => [
            'handover_date' => 'Tanggal Jual Beli',
            'received_date' => 'Tanggal Serah Aset',
            'statement' => 'Dengan ini, PT penjual menyatakan bahwa aset yang tercantum dalam berita acara ini dijual dan diserahkan kepada PT pembeli dalam kondisi fisik dan fungsional sebagaimana tercantum. PT pembeli menyatakan telah memeriksa dan menerima aset tersebut, serta akan mengelola dan mempertanggungjawabkan aset tersebut sesuai dengan ketentuan yang berlaku di lingkungan PT pembeli sejak tanggal penyerahan.',
            'statement_sender' => 'Dengan ini, PT penjual menyatakan bahwa aset yang tercantum dalam berita acara ini telah dijual dan diserahkan kepada PT pembeli dalam kondisi sebagaimana tercantum. Sejak tanggal penyerahan, hak milik, kewenangan, dan tanggung jawab sepenuhnya atas aset tersebut beralih kepada PT pembeli, dan PT penjual tidak lagi bertanggung jawab atas aset tersebut.',
            'statement_receiver' => 'Dengan ini, PT pembeli menyatakan telah memeriksa dan menerima aset tersebut dari PT penjual dalam kondisi sebagaimana tercantum dalam berita acara ini. PT pembeli mengakui bahwa sejak tanggal penyerahan, aset tersebut berada di bawah kewenangan dan tanggung jawab PT pembeli, dan akan mengelolanya sesuai dengan ketentuan yang berlaku di lingkungan PT pembeli.',
        ],
    ],

    // Signature roles on the document — typed name MVP (PRD §35). Only the two
    // people handing over and receiving the asset sign; there is no "Mengetahui".
    'signatories' => ['Yang Menyerahkan', 'Yang Menerima'],

    /*
    | The legal entities printed in the letterhead, exactly as the official
    | "Template Form Fixed Transfer Asset IT v1 (2026)" lists them. These are
    | fixed on the paper form - the same four names on every sheet - so they are
    | configuration, not master data lookup. The per-document "Entitas" field is a
    | different thing: which of these the sender or receiver belongs to.
    */
    'entities' => [
        'PT. Mahakarya Sukses Indonesia',
        'PT. Stein Perkasa Internasional',
        'PT. Mitra Elektro Perkasa',
        'PT. Perkasa Injeksi Indonesia',
        'PT. SUKA DESSERT INDONESIA',
    ],

    /*
    | Physical completeness items, per document type, as "Ada / Tidak Ada".
    |
    | Structured rather than a free-text accessories box, because the paper form
    | asks each item separately and a signed handover is the record of exactly
    | what came in the box. A single textarea cannot say "charger yes, mouse no"
    | in a way anybody can check later.
    */
    'kelengkapan' => [
        'FAT' => ['Laptop/PC', 'Charger', 'Mouse', 'Tas', 'Accessories'],
        'BAST' => ['Laptop', 'Charger', 'Mouse', 'Tas Laptop', 'Keyboard External', 'Accessories Lain'],
        'REPAIR' => ['Laptop/PC', 'Charger', 'Mouse', 'Tas', 'Accessories'],
        'DISPOSAL' => ['Unit', 'Charger', 'Mouse', 'Tas', 'Kabel', 'Accessories'],
        'JUALBELI' => [],
    ],

    // Wording carried on the face of the document, per type. The generic
    // template draws its heading from here so a RETURN does not arrive headed
    // "Form Transfer Fixed Asset IT".
    'labels' => [
        'FAT' => 'Form Transfer Fixed Asset IT',
        'BAST' => 'Berita Acara Serah Terima Aset IT',
        'REPAIR' => 'Form Serah Terima Perangkat untuk Perbaikan',
        'DISPOSAL' => 'Berita Acara Penghapusan Aset IT',
        'JUALBELI' => 'Berita Acara Jual Beli Aset IT antar PT',
    ],

    // Generated PDFs live here (local MVP; SharePoint later, PRD §37).
    'storage_path' => 'documents',
];
