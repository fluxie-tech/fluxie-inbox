# Botão "Atualizar do Google" dentro da seção Contato — plano curto

Achado da conferência visual no staging (v0.4.0-rc.1, 02/12): na ficha compacta da Fila, o botão "Atualizar do Google" fica fora
do bloco recolhível "Contato" (aparece solto entre o título "CONTATO" e "TICKET", mesmo com o bloco fechado).

- [ ] RED: `tests/Feature/Livewire/ContactCardTest.php` — na ficha compacta, o botão fica dentro do `<details>` do bloco Contato
  (antes do `</details>` que fecha esse bloco).
- [ ] Mover o botão para dentro do `x-disclosure` do bloco Contato em `resources/views/livewire/contacts/contact-card.blade.php`,
  alinhado à direita abaixo dos dados.
- [ ] Commit `fix: botão Atualizar do Google fica dentro do bloco Contato na ficha da Fila`.
