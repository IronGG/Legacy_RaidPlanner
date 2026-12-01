// Configuration centralisée des raids (mettre enabled: true pour ouvrir un raid)
window.LEGACY_RAIDS = [
  {
    id: 'ludra',
    value: 'Ludra',
    cardSub: 'Forge abyssale',
    subtitle: 'Forge abyssale',
    desc: "Ludra de la Tempête, un ancien dragon rebelle ressuscité par l'énergie des Abysses qui cherche à soumettre Atréia.",
    banner: './Mon profil _ Légion Legacy_files/raid-ludra-banner.jpg',
    enabled: true,
    progression: {
      connaissanceOptions: [
        { value: 'Débutant', label: 'Débutant' },
        { value: 'Intermédiaire', label: 'Intermédiaire' },
        { value: 'Confirmé', label: 'Confirmé' },
        { value: 'Référent', label: 'Expert / Référent' }
      ],
      connaissanceDefault: 'Référent',
      meilleureEtapeOptions: [
        { value: 'Découverte', label: 'Découverte' },
        { value: 'Rahu', label: 'Rahu' },
        { value: 'Ketu', label: 'Ketu' },
        { value: 'Ludra - try', label: 'Ludra - try' },
        { value: 'Ludra - proche', label: 'Ludra - proche' },
        { value: 'Ludra - clear', label: 'Ludra - clear' }
      ],
      meilleureEtapeDefault: 'Découverte',
      objectifOptions: [
        { value: 'Clear', label: 'First Clear / Clear' },
        { value: 'Progression', label: 'Progression' },
        { value: 'Apprentissage', label: 'Apprentissage' },
        { value: 'Flexible', label: 'Flexible' }
      ],
      objectifDefault: 'Clear'
    }
  },
  {
    id: 'prochainement',
    value: 'Prochainement',
    cardSub: '',
    subtitle: '',
    desc: 'Nouveau contenu de raid à venir.',
    banner: './Mon profil _ Légion Legacy_files/raid-prometun.jpg',
    enabled: true,
    progression: {
      connaissanceOptions: [
        { value: 'Débutant', label: 'Débutant' },
        { value: 'Intermédiaire', label: 'Intermédiaire' },
        { value: 'Confirmé', label: 'Confirmé' },
        { value: 'Référent', label: 'Expert / Référent' }
      ],
      connaissanceDefault: 'Débutant',
      meilleureEtapeOptions: [
        { value: 'Découverte', label: 'Découverte' },
        { value: 'Entrée', label: 'Entrée' },
        { value: 'Boss intermédiaire', label: 'Boss intermédiaire' },
        { value: 'Clear', label: 'Clear' }
      ],
      meilleureEtapeDefault: 'Découverte',
      objectifOptions: [
        { value: 'Clear', label: 'First Clear / Clear' },
        { value: 'Progression', label: 'Progression' },
        { value: 'Apprentissage', label: 'Apprentissage' },
        { value: 'Flexible', label: 'Flexible' }
      ],
      objectifDefault: 'Progression'
    }
  }
];
