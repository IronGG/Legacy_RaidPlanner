(() => {
"use strict";

const root = document.querySelector(".stuff-content");
const $ = (selector) => root.querySelector(selector);
const make = (tag, className = "", text = "") => {
  const element = document.createElement(tag);
  if (className) element.className = className;
  if (text !== "") element.textContent = text;
  return element;
};
const number = new Intl.NumberFormat("fr-FR");
const format = (value) => value == null ? "—" : typeof value === "number" ? number.format(value) : String(value);
const slots = {
  MainHand: "Arme principale", SubHand: "Main secondaire", Helmet: "Casque", Shoulder: "Épaulières",
  Torso: "Torse", Gloves: "Gants", Pants: "Jambières", Boots: "Bottes", Cape: "Cape", Belt: "Ceinture",
  Necklace: "Collier", Earring1: "Boucle d’oreille 1", Earring2: "Boucle d’oreille 2",
  Ring1: "Anneau 1", Ring2: "Anneau 2", Bracelet1: "Bracelet 1", Bracelet2: "Bracelet 2",
  Rune1: "Rune 1", Rune2: "Rune 2", Amulet: "Amulette"
};
const grade = {
  Common: "Commun", Special: "Spécial", Uncommon: "Peu commun", Rare: "Rare",
  Unique: "Unique", Legend: "Légendaire", Epic: "Épique", Mythic: "Mythique"
};
const classSlugs = {
  Gladiateur: "gladiator", Templier: "templar", Assassin: "assassin", Rôdeur: "ranger",
  Sorcier: "sorcerer", Spiritualiste: "elementalist", Clerc: "cleric", Aède: "chanter"
};
const imageHosts = new Set(["assets.playnccdn.com", "profileimg.plaync.com", "fizz-download.playnccdn.com"]);
const characterAssets = "https://assets.playnccdn.com/static-aion2/characters/img/";
const dialog = root?.querySelector("#stuff-dialog");
const detailContent = root?.querySelector("#detail-content");
let pressedBackdrop = false;
let boardId;
let detailTrigger;

function artwork(url, className = "", alt = "", fallback = "assets/favicon.svg") {
  let source;
  try {
    const parsed = new URL(url);
    if (parsed.protocol === "https:" && imageHosts.has(parsed.hostname)) source = parsed.href;
  } catch {
    source = null;
  }
  const image = make("img", className);
  image.alt = alt;
  image.decoding = "async";
  image.referrerPolicy = "no-referrer";
  if (source || fallback) image.src = source || fallback;
  if (fallback) image.addEventListener("error", () => { image.src = fallback; }, { once: true });
  return image;
}

function sectionHead(title, hint) {
  const element = make("div", "section-head");
  element.append(make("h2", "", title), make("small", "", hint));
  return element;
}

function detailsHeading(icon, rarity, title, caption) {
  const content = make("div");
  const heading = make("div", "detail-heading");
  heading.dataset.grade = rarity || "";
  const text = make("div");
  const name = make("h2", "", title);
  name.id = "detail-title";
  text.append(name, make("small", "", caption));
  heading.append(artwork(icon, "icon"), text);
  content.append(heading);
  return content;
}

function labelFor(slot) {
  const appearanceSlots = { Wings: "Ailes", SwordMain: "Arme principale", ShoulderWear: "Parure d’épaules" };
  return slots[slot] || appearanceSlots[slot] || slot.replace(/^Arcana(\d+)$/, "Arcana $1");
}

function buildSnapshot(character) {
  const pieces = new Map((character.equipment ?? []).map((item) => [
    item.slotPosName, { item, detail: character.details?.[item.slotPosName] }
  ]));
  const boards = (character.info?.daevanion?.boardList ?? []).map((board) => ({
    ...board, detail: character.boards?.[board.id]
  }));
  const companion = character.companions?.pet;
  const wings = character.companions?.wing;
  return {
    pieces, boards, companion,
    wings: wings?.name ? {
      item: { ...wings, slotPosName: "Wings" },
      detail: character.companions.wingDetail
    } : null,
    wingAppearance: character.companions?.wingSkin,
    appearances: character.appearances ?? [],
    skills: character.skills ?? [],
    characterClass: character.info?.profile?.className || root.dataset.characterClass,
    characterLevel: character.info?.profile?.characterLevel ?? Number(root.dataset.characterLevel),
    titles: character.info?.title,
    titleId: character.info?.profile?.titleId,
    stats: character.info?.stat?.statList ?? [],
    combatPower: character.info?.profile?.combatPower
  };
}

function upgrade(item) {
  return [
    item.enchantLevel > 0 && "+" + item.enchantLevel,
    item.exceedLevel > 0 && "Dép. +" + item.exceedLevel
  ].filter(Boolean).join(" · ");
}

function itemInfo(item, detail) {
  return [
    detail?.gradeName || grade[item.grade] || item.grade,
    item.enchantLevel === 0 ? "+0" : upgrade(item)
  ].filter(Boolean).join(" · ");
}

function itemTile(slot, piece, card = false) {
  const { item, detail } = piece ?? {};
  const tile = make(item ? "button" : "div", card ? "arcana-card" : "slot");
  tile.dataset.grade = item?.grade || "";
  if (item) tile.type = "button";
  const title = make("span");
  const arcanaPosition = Number(slot.slice(6));
  const icon = item ? artwork(item.icon, "icon") : card && arcanaPosition
    ? artwork("https://assets.playnccdn.com/static-aion2/characters/img/info/slot/slot_" + (40 + arcanaPosition) + ".png", "icon")
    : make("span", "icon", "—");
  title.append(make("small", "", labelFor(slot)), make("strong", "", item?.name || "Disponible"));
  tile.append(icon, title);
  if (!item) return tile;
  const level = detail?.level;
  tile.append(make("small", "upgrade", itemInfo(item, detail) + (card && level != null ? " · Niv. " + level : "")));
  return openSheet(tile, () => itemDetails(piece));
}

function openSheet(tile, renderSheet) {
  tile.setAttribute("aria-haspopup", "dialog");
  tile.addEventListener("click", () => {
    detailTrigger = tile;
    pressedBackdrop = false;
    const sheet = renderSheet();
    $("#detail-heading").replaceChildren(sheet.firstElementChild);
    detailContent.replaceChildren(...sheet.childNodes);
    dialog.showModal();
    detailContent.scrollTop = 0;
  });
  return tile;
}

function equipmentTab(build) {
  const items = build.pieces;
  const layout = make("div", "frame equipment-layout");
  layout.append(sectionHead("Équipement", "Sélectionne un objet pour consulter sa fiche."));
  const columns = [make("div", "slot-column"), make("div", "slot-column")];
  const keys = Object.keys(slots);
  columns[0].append(make("h3", "", "Armes et armures"), ...keys.slice(0, 10).map((slot) => itemTile(slot, items.get(slot))));
  const unknown = [...items].filter(([slot]) => !(slot in slots) && !slot.startsWith("Arcana"));
  columns[1].append(make("h3", "", "Accessoires"), ...keys.slice(10).map((slot) => itemTile(slot, items.get(slot))),
    ...unknown.map(([slot, piece]) => itemTile(slot, piece)));
  const companions = make("section", "gear-companions");
  companions.append(make("h3", "", "Ailes et familier"));
  const equipped = make("div", "profile-grid");
  const pet = build.companion;
  const petCaption = ["Familier", pet?.level != null && "Niv. " + pet.level].filter(Boolean).join(" · ");
  equipped.append(
    build.wings ? itemTile("Wings", build.wings) : make("p", "empty", "Ailes non renseignées."),
    pet?.name ? profileEntry(pet.icon, pet.name, petCaption, "", () => {
      const sheet = detailsHeading(pet.icon, "", pet.name, petCaption);
      sheet.append(make("p", "stat-note empty", "Les bonus actifs et la progression de la collection de familiers ne sont pas publiés sur le profil."));
      return sheet;
    })
      : make("p", "empty", "Familier non renseigné.")
  );
  companions.append(equipped);
  if ([...items.keys()].some((slot) => !slot.startsWith("Arcana"))) layout.append(...columns);
  if (build.companion?.name || build.wings) layout.append(companions);
  return layout;
}

function arcanaTab(build) {
  const frame = make("div", "frame tab-frame");
  const cards = make("div", "arcana-grid");
  const items = [...build.pieces.keys()].filter((slot) => slot.startsWith("Arcana"));
  const count = Math.max(6, ...items.map((slot) => Number(slot.slice(6))).filter(Number.isFinite));
  for (let index = 1; index <= count; index += 1) {
    const slot = "Arcana" + index;
    cards.append(itemTile(slot, build.pieces.get(slot), true));
  }
  frame.append(sectionHead("Arcanas", items.length + " / " + count + " emplacements équipés"), cards);
  return frame;
}

function statsTab(build) {
  const frame = make("div", "frame tab-frame");
  const grid = make("div", "stat-columns");
  const stats = [...build.stats];
  const combatPower = build.combatPower;
  if (combatPower != null && !stats.some((stat) => stat.type === "CombatPower")) {
    stats.unshift({ type: "CombatPower", name: "Puissance de combat (CP)", value: combatPower });
  }
  frame.append(sectionHead("Statistiques globales", "Valeurs du personnage publiées par AION 2."));
  const groups = [
    ["Puissance et équipement", (stat) => ["ItemLevel", "CombatPower"].includes(stat.type)],
    ["Attributs principaux", (stat) => ["STR", "DEX", "INT", "CON", "AGI", "WIS"].includes(stat.type)],
    ["Attributs divins", (stat) => ["Justice", "Freedom", "Illusion", "Life", "Time", "Destruction", "Death", "Wisdom", "Destiny", "Space"].includes(stat.type)]
  ];
  for (const [title, matches] of groups) addGroup(title, stats.filter(matches));
  addGroup("Autres caractéristiques", stats.filter((stat) => !groups.some(([, matches]) => matches(stat))));
  frame.append(grid);
  return frame;

  function addGroup(title, group) {
    if (!group.length) return;
    const section = make("section", "details-block");
    const list = make("dl", "stat-list");
    section.append(make("h3", "", title));
    for (const stat of group) {
      const row = make("div", "stat-row stat-value");
      row.append(make("dt", "", stat.type === "ItemLevel" ? "Niveau d’objet (GS)" : stat.name), make("dd", "", format(stat.value)));
      list.append(row);
    }
    section.append(list);
    grid.append(section);
  }
}

function profileEntry(icon, title, caption, rarity, renderSheet) {
  const row = make(renderSheet ? "button" : "div", "profile-entry");
  const text = make("div", "profile-entry-text");
  text.append(make("strong", "", title), make("small", "", caption));
  if (icon) row.append(artwork(icon, "icon"));
  row.append(text);
  if (rarity) row.dataset.grade = rarity;
  if (!renderSheet) return row;
  row.type = "button";
  return openSheet(row, renderSheet);
}

function skillsTab(build) {
  const frame = make("div", "frame tab-frame");
  frame.append(sectionHead("Compétences et Stigmas", "E · Stigma équipé"));
  const groups = [
    ["Actives", (skill) => skill.category === "Active"],
    ["Passives", (skill) => skill.category === "Passive"],
    ["Stigmas", (skill) => ["Dp", "Stigma"].includes(skill.category)]
  ];
  const other = build.skills.filter((skill) => !groups.some(([, matches]) => matches(skill)));
  const panels = make("div", "skill-grid");
  for (const [title, matches] of groups) addSkills(title, build.skills.filter(matches));
  if (other.length) addSkills("Autres compétences", other);
  frame.append(panels);
  return frame;

  function addSkills(title, skills) {
    const panel = make("section", "details-block");
    panel.append(make("h3", "", title));
    const rows = make("div", "skill-icons");
    rows.append(...skills.map((skill) => {
      const unlocked = skill.acquired === 1 && skill.skillLevel > 0;
      const equipped = title === "Stigmas" && skill.acquired === 1 && skill.equip === 1;
      const belowRequiredLevel = build.characterLevel != null && build.characterLevel < skill.needLevel;
      const caption = [skill.acquired ? "Niv. " + (skill.skillLevel ?? 0) : "Non acquise",
        !unlocked ? "Verrou affiché par le profil" : "", equipped ? "Équipée" : ""].filter(Boolean).join(" · ");
      const button = make("button", "skill-tile");
      button.type = "button";
      button.dataset.skill = skill.id;
      button.setAttribute("aria-label", skill.name + " · " + caption);
      button.classList.toggle("skill-locked", !unlocked);
      button.append(artwork(skill.icon, "skill-art"));
      if (!unlocked) button.append(artwork(characterAssets + "info/icon_lock.png", "skill-lock"));
      if (unlocked || belowRequiredLevel) {
        const level = make("span", "skill-level", (unlocked ? "" : "Nv. ") + (unlocked ? skill.skillLevel : skill.needLevel));
        level.setAttribute("aria-hidden", "true");
        button.append(level);
      }
      if (equipped) {
        const badge = make("span", "skill-equipped", "E");
        badge.setAttribute("aria-hidden", "true");
        button.append(badge);
      }
      return openSheet(button, () => {
        const sheet = detailsHeading(skill.icon, "", skill.name, title + " · " + caption);
        const lines = skill.needLevel > 0 ? ["Niveau requis · " + skill.needLevel] : [];
        if (skill.desc) lines.push(skill.desc);
        listSection(sheet, "Profil du personnage", lines);
        if (!skill.desc) sheet.append(make("p", "empty", "Le profil public affiche son niveau et son état."));
        return sheet;
      });
    }));
    panel.append(skills.length ? rows : make("p", "empty", "Aucune compétence renseignée."));
    panels.append(panel);
  }
}

function progressionTab(build) {
  const frame = make("div", "frame tab-frame");
  frame.append(sectionHead("Progression"));
  const panels = make("div", "progression-grid");
  const titles = build.titles;
  const titlePanel = make("section", "details-block");
  titlePanel.append(make("h3", "", "Titres"));
  if (titles) {
    titlePanel.append(make("p", "", format(titles.ownedCount) + " / " + format(titles.totalCount) + " titres obtenus"));
    const categories = { Attack: "Attaque", Defense: "Défense", Etc: "Divers" };
    const entries = make("div", "profile-grid");
    const order = Object.keys(categories);
    const equippedTitles = [...(titles.titleList ?? [])].sort((a, b) => order.indexOf(a.equipCategory) - order.indexOf(b.equipCategory));
    entries.append(...equippedTitles.map((title) => {
      const equipped = title.id === build.titleId;
      const caption = [categories[title.equipCategory], "Titre équipé", equipped ? "Affiché" : ""].filter(Boolean).join(" · ");
      return profileEntry("", title.name, caption, title.grade, () => {
        const sheet = detailsHeading("", title.grade, title.name, caption);
        if (title.ownedCount != null && title.totalCount != null) {
          sheet.append(make("p", "empty", title.ownedCount + " / " + title.totalCount + " dans la catégorie"));
        }
        listSection(sheet, "Bonus de catégorie publiés", (title.statList ?? []).map((effect) => effect.desc).filter(Boolean));
        listSection(sheet, "Bonus du titre équipé", (title.equipStatList ?? []).map((effect) => effect.desc).filter(Boolean));
        return sheet;
      });
    }));
    titlePanel.append(entries);
  } else {
    titlePanel.append(make("p", "empty", "Titres indisponibles dans cette capture."));
  }

  const appearances = make("section", "details-block");
  appearances.append(make("h3", "", "Apparences équipées"));
  const skins = [...build.appearances.filter((skin) => skin?.name)];
  if (build.wingAppearance?.name) skins.push({ ...build.wingAppearance, slotPosName: "Wings" });
  const skinRows = make("div", "profile-grid");
  skinRows.append(...skins.map((skin) => profileEntry(skin.icon, skin.name, labelFor(skin.slotPosName || "Apparence"), skin.grade)));
  appearances.append(skins.length ? skinRows : make("p", "empty", "Aucune apparence renseignée."));

  const attributes = make("section", "details-block");
  attributes.append(make("h3", "", "Effets des attributs"));
  const effects = make("div", "profile-grid");
  for (const stat of build.stats.filter((entry) => entry.statSecondList?.length)) {
    effects.append(profileEntry("", stat.name, "Effets associés · " + format(stat.value), "", () => {
      const sheet = detailsHeading("", "", stat.name, "Valeur du profil · " + format(stat.value));
      listSection(sheet, "Effets associés à cet attribut", stat.statSecondList);
      return sheet;
    }));
  }
  attributes.append(effects);
  if (titles) panels.append(titlePanel);
  if (skins.length) panels.append(appearances);
  if (effects.childElementCount) panels.append(attributes);
  frame.append(panels);
  return frame;
}

function plain(value) {
  return String(value ?? "").replace(/<br\s*\/?\s*>/gi, "\n").replace(/<\/?[\w:-]+(?:\s[^>]*)?>/g, "");
}

function listSection(parent, title, lines) {
  if (!lines.length) return;
  const block = make("section", "detail-section");
  block.append(make("h3", "", title));
  const list = make("ul");
  for (const line of lines) {
    const row = make("li");
    if (typeof line === "string") {
      row.textContent = plain(line);
    } else {
      const name = make("span", "detail-line-name", plain(line.name));
      if (line.grade) name.dataset.grade = line.grade;
      if (line.icon) row.append(artwork(line.icon, "detail-line-icon"));
      row.append(name, plain(line.suffix));
    }
    list.append(row);
  }
  block.append(list);
  parent.append(block);
}

function itemDetails({ item, detail }) {
  const head = detailsHeading(item.icon, item.grade, item.name, [labelFor(item.slotPosName), itemInfo(item, detail), detail?.categoryName].filter(Boolean).join(" · "));
  if (!detail) {
    head.append(make("p", "empty", "Aucun détail AION 2 enregistré pour cet objet."));
    return head;
  }
  const enhancements = [];
  if (detail.level != null) enhancements.push("Niveau d’objet " + detail.level);
  if (detail.equipLevel != null) enhancements.push("Niveau requis " + detail.equipLevel);
  const enchantLevel = item.enchantLevel ?? detail.enchantLevel;
  if (enchantLevel != null) {
    enhancements.push("Enchantement +" + enchantLevel + (detail.maxEnchantLevel != null ? " / +" + detail.maxEnchantLevel : ""));
  }
  if (detail.surpassable || item.exceedLevel > 0) {
    enhancements.push("Dépassement +" + (item.exceedLevel ?? 0) + (detail.maxExceedEnchantLevel != null ? " / +" + detail.maxExceedEnchantLevel : ""));
  }
  listSection(head, "Améliorations", enhancements);
  listSection(head, "Statistiques principales", (detail.mainStats ?? []).map((stat) => {
    const value = stat.minValue == null ? stat.value : stat.minValue + "–" + stat.value;
    const extra = Number.parseFloat(stat.extra) ? " (" + (String(stat.extra).startsWith("-") ? "" : "+") + stat.extra + ")" : "";
    return stat.name + " " + value + extra + (stat.exceed ? " · Dépassement" : "");
  }));
  const soul = detail.soulBindRate != null ? ["Lien d’âme à " + detail.soulBindRate + " %"] : [];
  const secondary = (detail.subStats ?? []).map((stat) => stat.name + " " + stat.value + (stat.added ? " · Ligne ajoutée" : ""));
  const skills = (detail.subSkills ?? []).map((skill) => ({
    name: skill.name, icon: skill.icon,
    suffix: " +" + skill.level + (skill.added ? " · Ligne ajoutée" : "")
  }));
  listSection(head, "Statistiques secondaires et Lien d’âme", [...soul, ...secondary, ...skills]);
  listSection(head, "Pierres serties", [
    ...(detail.magicStoneStat ?? []).map((stone) => ({ ...stone, suffix: " " + stone.value })),
    ...(detail.godStoneStat ?? []).map((stone) => ({ ...stone, suffix: stone.desc ? "\n" + stone.desc : "" })),
    ...(detail.magicStoneSlotCount != null ? ["Pierres de mana · " + (detail.magicStoneStat?.length ?? 0) + " / " + detail.magicStoneSlotCount] : []),
    ...(detail.godStoneSlotCount != null ? ["Pierres sacrées · " + (detail.godStoneStat?.length ?? 0) + " / " + detail.godStoneSlotCount] : [])
  ]);
  if (detail.desc) listSection(head, "Effets et description", [detail.desc]);
  if (detail.set) {
    const set = detail.set;
    listSection(head, "Bonus d’ensemble · " + set.name, (set.bonuses ?? []).flatMap((bonus) => [
      bonus.degree + " pièces · " + (set.equippedCount >= bonus.degree ? "Actif" : "Inactif"),
      ...(bonus.descriptions ?? [])
    ]));
    listSection(head, "Pièces de l’ensemble", (set.items ?? []).map((piece) => ({
      name: piece.name, grade: piece.grade, suffix: piece.equipped ? " · Équipée" : ""
    })));
  }
  if (detail.sources?.length) listSection(head, "Obtention", detail.sources);
  return head;
}

function appendBoardBonuses(container, detail) {
  if (!detail) {
    container.append(make("p", "empty", "Détail du tableau indisponible dans cette capture."));
    return;
  }
  const stats = (detail.openStatEffectList ?? []).map((effect) => effect.desc).filter(Boolean);
  const skills = (detail.openSkillEffectList ?? []).map((effect) => effect.desc).filter(Boolean);
  listSection(container, "Bonus de statistiques obtenus", stats);
  listSection(container, "Bonus de compétences obtenus", skills);
  if (!stats.length && !skills.length) container.append(make("p", "empty", "Aucun bonus obtenu"));
}

function boardTab(build) {
  const frame = make("div", "frame tab-frame");
  frame.append(sectionHead("Daevanion", "Sélectionne un nœud pour afficher ses effets."));
  const boards = build.boards;
  if (!boards.length) {
    frame.append(make("p", "empty", "Tableaux indisponibles dans cette capture."));
    return frame;
  }
  const current = boards.find((board) => board.id === boardId) ?? boards[0];
  const picker = make("div", "board-picker");
  picker.setAttribute("role", "group");
  picker.setAttribute("aria-label", "Tableaux Daevanion");
  for (const board of boards) {
    const button = make("button");
    button.type = "button";
    button.dataset.board = board.id;
    button.setAttribute("aria-pressed", String(current.id === board.id));
    button.append(artwork(board.icon), board.name, make("small", "", board.openPercent + " %"));
    button.addEventListener("click", () => {
      boardId = board.id;
      renderTab("board");
      $("#stuff-board [aria-pressed='true']")?.focus({ preventScroll: true });
    });
    picker.append(button);
  }
  frame.append(picker);
  const details = current.detail;
  if (!details?.nodeList?.length) {
    frame.append(make("p", "empty", "Détail du tableau indisponible dans cette capture."));
    return frame;
  }
  const layout = make("div", "board-layout");
  const graphPane = make("div");
  const legend = make("div", "board-legend");
  const showLinks = make("input");
  showLinks.type = "checkbox";
  const linkLabel = make("label");
  linkLabel.append(showLinks, "Voisinages indicatifs");
  const zoom = make("select");
  for (const [value, label] of [[28, "Compact"], [40, "Normal"], [54, "Agrandir"]]) {
    zoom.add(new Option(label, value));
  }
  zoom.value = matchMedia("(max-width: 700px)").matches ? "28" : "40";
  const zoomLabel = make("label");
  zoomLabel.append("Zoom", zoom);
  legend.append(make("span", "", "Nœuds lumineux · débloqués"), linkLabel, zoomLabel);
  const scroll = make("div", "board-scroll");
  scroll.tabIndex = 0;
  scroll.setAttribute("aria-label", "Grille de " + current.name);
  const nodeInfo = make("section", "details-block node-info");
  nodeInfo.setAttribute("aria-live", "polite");
  const nodeContent = make("div");
  nodeContent.id = "node-effects";
  nodeContent.append(make("p", "empty", "Sélectionne un nœud sur la grille."));
  nodeInfo.append(make("h3", "", "Nœud sélectionné"), nodeContent);
  let activeNodeId;
  let activeButton;
  function showNode(node, button, title, state) {
    activeButton?.setAttribute("aria-pressed", "false");
    activeButton = button;
    activeNodeId = node.nodeId;
    button.setAttribute("aria-pressed", "true");
    nodeContent.replaceChildren(make("strong", "", title), make("p", "empty", state));
    const effects = (node.effectList ?? []).map((effect) => effect.desc).filter(Boolean);
    if (effects.length) {
      const list = make("ul");
      list.append(...effects.map((effect) => make("li", "", plain(effect))));
      nodeContent.append(list);
    }
  }
  function draw() {
    const graph = makeGraph(details.nodeList, Number(zoom.value), showLinks.checked, activeNodeId, showNode, build.characterClass);
    activeButton = graph.querySelector("[aria-pressed='true']");
    scroll.replaceChildren(graph);
    requestAnimationFrame(() => {
      scroll.scrollLeft = Math.max(0, (scroll.scrollWidth - scroll.clientWidth) / 2);
    });
  }
  showLinks.addEventListener("change", draw);
  zoom.addEventListener("change", draw);
  graphPane.append(legend, scroll, make("small", "", "Les pointillés relient les cases voisines. Le profil officiel fournit les positions, sans liste de connexions."));
  const summary = make("div", "details-block");
  const progress = make("progress");
  progress.max = current.totalNodeCount;
  progress.value = current.openNodeCount;
  progress.setAttribute("aria-label", "Nœuds débloqués");
  summary.append(make("h3", "", current.name), progress, make("p", "", current.openNodeCount + " / " + current.totalNodeCount + " nœuds · " + current.openPercent + " %"));
  if (!current.open) summary.append(make("small", "", "Tableau verrouillé"));
  appendBoardBonuses(summary, details);
  const sidebar = make("div");
  sidebar.append(nodeInfo, summary);
  layout.append(graphPane, sidebar);
  frame.append(layout);
  draw();
  return frame;
}

function makeGraph(nodeList, step, showLinks, activeNodeId, showNode, characterClass) {
  const nodes = nodeList.filter((node) => node.type !== "None").sort((a, b) => a.row - b.row || a.col - b.col);
  const graph = make("div", "graph");
  if (!nodes.length) return graph;
  const top = Math.min(...nodes.map((node) => node.row));
  const left = Math.min(...nodes.map((node) => node.col));
  const rowCount = Math.max(...nodes.map((node) => node.row)) - top + 1;
  const colCount = Math.max(...nodes.map((node) => node.col)) - left + 1;
  graph.style.gridTemplate = "repeat(" + rowCount + ", " + step + "px) / repeat(" + colCount + ", " + step + "px)";
  graph.style.setProperty("--node-size", (step - 2) + "px");
  const svgNS = "http://www.w3.org/2000/svg";
  if (showLinks) {
    const lines = document.createElementNS(svgNS, "svg");
    lines.setAttribute("aria-hidden", "true");
    lines.setAttribute("viewBox", [0, 0, colCount * step, rowCount * step].join(" "));
    const positions = new Map(nodes.map((node) => [node.row + ":" + node.col, node]));
    for (const node of nodes) {
      for (const [dr, dc] of [[1, 0], [0, 1]]) {
        const next = positions.get((node.row + dr) + ":" + (node.col + dc));
        if (!next) continue;
        const line = document.createElementNS(svgNS, "line");
        const x = (node.col - left + .5) * step;
        const y = (node.row - top + .5) * step;
        line.setAttribute("x1", x);
        line.setAttribute("y1", y);
        line.setAttribute("x2", x + dc * step);
        line.setAttribute("y2", y + dr * step);
        line.setAttribute("stroke", node.open && next.open ? "#c0a266" : "#6f6084");
        line.setAttribute("stroke-dasharray", "2 2");
        lines.append(line);
      }
    }
    graph.append(lines);
  }
  for (const node of nodes) {
    const start = node.type === "Start";
    const button = make("button", "node" + (node.open ? " unlocked" : "") + (start ? " start" : ""));
    button.type = "button";
    button.dataset.grade = node.grade;
    button.style.gridArea = (node.row - top + 1) + " / " + (node.col - left + 1);
    const state = start ? "Point de départ" : node.open ? "Débloqué" : "Verrouillé";
    const slug = classSlugs[characterClass];
    const iconName = start && slug ? "start_" + slug : String(node.grade || "").toLowerCase() + (node.open ? "_open" : "");
    const icon = /^start_[a-z]+$|^(common|rare|legend|unique)(_open)?$/.test(iconName)
      ? characterAssets + "daevanion/board_icon_" + iconName + ".png" : node.icon;
    const title = node.name || state;
    button.setAttribute("aria-label", title + " · " + state);
    button.setAttribute("aria-controls", "node-effects");
    button.setAttribute("aria-pressed", String(node.nodeId === activeNodeId));
    button.append(artwork(icon, "", "Icône indisponible", ""));
    button.addEventListener("click", () => showNode(node, button, title, state));
    graph.append(button);
  }
  return graph;
}

const renderers = { equipment: equipmentTab, arcana: arcanaTab, skills: skillsTab, board: boardTab, stats: statsTab, progression: progressionTab };
const tabList = root?.querySelector(".stuff-tabs");
const tabButtons = [...(tabList?.querySelectorAll("[role=tab]") ?? [])];
const build = root ? buildSnapshot(JSON.parse($("#stuff-data").content.textContent)) : null;
let activeTab;

function renderTab(id) {
  const panel = $("#stuff-" + id);
  panel.replaceChildren(renderers[id](build));
}

function activate(button, focus = false) {
  const id = button.getAttribute("aria-controls").slice("stuff-".length);
  for (const tab of tabButtons) {
    const active = tab === button;
    tab.setAttribute("aria-selected", String(active));
    tab.tabIndex = active ? 0 : -1;
    $("#" + tab.getAttribute("aria-controls")).hidden = !active;
  }
  if (id !== activeTab && !$("#stuff-" + id).childElementCount) renderTab(id);
  activeTab = id;
  if (focus) button.focus();
}

if (tabButtons.length) {
  for (const button of tabButtons) button.addEventListener("click", () => activate(button));
  tabList.addEventListener("keydown", (event) => {
    const index = tabButtons.indexOf(event.target);
    if (index < 0) return;
    const last = tabButtons.length - 1;
    const targets = {
      ArrowRight: index === last ? 0 : index + 1,
      ArrowLeft: index === 0 ? last : index - 1,
      Home: 0, End: last
    };
    if (!Object.hasOwn(targets, event.key)) return;
    event.preventDefault();
    activate(tabButtons[targets[event.key]], true);
  });
  dialog.querySelector(".dismiss").addEventListener("click", () => dialog.close());
  dialog.addEventListener("close", () => detailTrigger?.focus({ preventScroll: true }));
  dialog.addEventListener("pointerdown", (event) => { pressedBackdrop = event.target === dialog; });
  dialog.addEventListener("click", (event) => {
    if (pressedBackdrop && event.target === dialog) dialog.close();
    pressedBackdrop = false;
  });
  activate(tabButtons[0]);
  tabList.hidden = false;
}

const form = document.getElementById("stuff-refresh");
if (form) {
  const button = form.querySelector("button");
  const waitMessage = document.getElementById("stuff-refresh-wait");
  const status = document.getElementById("stuff-refresh-status");
  const clockOffset = Number(form.dataset.serverTime) - Date.now() / 1000;
  const now = () => Date.now() / 1000 + clockOffset;
  let until = Number(form.dataset.refreshAt);
  let loading = false;

  function updateButton() {
    const seconds = Math.max(0, Math.ceil(until - now()));
    button.disabled = loading || seconds > 0;
    waitMessage.textContent = !loading && seconds > 0
      ? "Nouvelle actualisation dans " + Math.floor(seconds / 60) + " min " + (seconds % 60) + " s"
      : "";
  }

  async function send(action, token = "") {
    const body = new URLSearchParams(new FormData(form));
    body.set("action", action);
    body.set("format", "json");
    if (token) body.set("token", token);
    const response = await fetch(form.getAttribute("action") || location.href, {
      method: "POST", body, signal: AbortSignal.timeout(24000)
    });
    const result = await response.json();
    if (Number.isFinite(result.until)) until = result.until;
    return result;
  }

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (loading || now() < until) return;
    loading = true;
    until = Math.max(until, now() + 30);
    form.setAttribute("aria-busy", "true");
    updateButton();
    status.textContent = "Récupération des données AION 2…";
    try {
      let result = await send("refresh");
      let token = result.token;
      while (token && ["progress", "wait"].includes(result.status)) {
        if (result.status === "progress") {
          status.textContent = "Récupération des détails · " + result.completed + " / " + result.total;
        }
        await new Promise((resolve) => setTimeout(resolve, result.delay));
        result = await send("refresh_step", token);
        token = result.token || token;
      }
      if (["done", "partial", "error", "limited"].includes(result.status)) {
        location.reload();
        return;
      }
      status.textContent = result.notice || "L’actualisation est temporairement indisponible.";
    } catch {
      status.textContent = "Actualisation interrompue. Les données enregistrées restent disponibles.";
    }
    loading = false;
    form.removeAttribute("aria-busy");
    updateButton();
  });
  updateButton();
  setInterval(updateButton, 1000);
}
})();

