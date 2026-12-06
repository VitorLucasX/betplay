<?php

namespace App\Services\Achievements;

final class Catalog
{
    /**
     * @return array<string, string>
     */
    public static function categories(): array
    {
        return [
            'primeiros-passos' => 'Primeiros passos',
            'experiencia' => 'Experiência',
            'acertos' => 'Acertos',
            'multiplas' => 'Múltiplas',
            'pontuacao' => 'Pontuação',
            'sequencias' => 'Sequências',
            'temporadas' => 'Temporadas',
        ];
    }

    /**
     * @return list<array{code: string, category: string, name: string, description: string, criterion: string, tier: string, metric: string, target: int|string}>
     */
    public static function all(): array
    {
        return [
            self::item('primeiro-bilhete', 'primeiros-passos', 'Primeiro Bilhete', 'Você registrou a primeira aposta.', 'Primeira aposta realizada', 'bronze', 'tickets', 1),
            self::item('primeiro-acerto', 'primeiros-passos', 'Primeiro Acerto', 'Você acertou a primeira seleção liquidada.', 'Primeira seleção vencedora liquidada', 'silver', 'hits', 1),
            self::item('primeiro-green', 'primeiros-passos', 'Primeiro Green', 'Você ganhou um bilhete com todas as seleções certas.', 'Primeiro bilhete totalmente vencedor', 'gold', 'greens', 1),
            self::item('veterano', 'experiencia', 'Veterano', 'Dez seleções já foram liquidadas.', '10 seleções liquidadas', 'bronze', 'settled', 10),
            self::item('experiente', 'experiencia', 'Experiente', 'Cinquenta seleções liquidadas.', '50 seleções liquidadas', 'silver', 'settled', 50),
            self::item('especialista', 'experiencia', 'Especialista', 'Cem seleções liquidadas.', '100 seleções liquidadas', 'gold', 'settled', 100),
            self::item('lenda', 'experiencia', 'Lenda', 'Quinhentas seleções liquidadas.', '500 seleções liquidadas', 'legend', 'settled', 500),
            self::item('bom-comeco', 'acertos', 'Bom Começo', 'Cinco seleções vencedoras.', '5 seleções vencedoras', 'bronze', 'hits', 5),
            self::item('consistente', 'acertos', 'Consistente', 'Vinte e cinco seleções vencedoras.', '25 seleções vencedoras', 'silver', 'hits', 25),
            self::item('maquina-de-acertos', 'acertos', 'Máquina de Acertos', 'Cem seleções vencedoras.', '100 seleções vencedoras', 'gold', 'hits', 100),
            self::item('emocao-em-dobro', 'multiplas', 'Emoção em Dobro', 'A primeira múltipla fechou inteira.', 'Primeira múltipla vencedora', 'bronze', 'multiples', 1),
            self::item('multiplicador', 'multiplas', 'Multiplicador', 'Cinco múltiplas inteiras vencedoras.', '5 múltiplas vencedoras', 'silver', 'multiples', 5),
            self::item('mestre-das-multiplas', 'multiplas', 'Mestre das Múltiplas', 'Vinte múltiplas inteiras vencedoras.', '20 múltiplas vencedoras', 'gold', 'multiples', 20),
            self::item('pontos-100', 'pontuacao', '100 Pontos', 'A pontuação do ranking chegou a 100.', 'Alcançar 100 pontos no ranking', 'bronze', 'points', '100.00'),
            self::item('pontos-500', 'pontuacao', '500 Pontos', 'A pontuação do ranking chegou a 500.', 'Alcançar 500 pontos no ranking', 'silver', 'points', '500.00'),
            self::item('pontos-1000', 'pontuacao', '1.000 Pontos', 'A pontuação do ranking chegou a 1.000.', 'Alcançar 1.000 pontos no ranking', 'gold', 'points', '1000.00'),
            self::item('pontos-5000', 'pontuacao', '5.000 Pontos', 'A pontuação do ranking chegou a 5.000.', 'Alcançar 5.000 pontos no ranking', 'legend', 'points', '5000.00'),
            self::item('embalado', 'sequencias', 'Embalado', 'Três acertos seguidos, sem derrota ou anulação no meio.', '3 seleções vencedoras consecutivas', 'bronze', 'streak', 3),
            self::item('invicto', 'sequencias', 'Invicto', 'Cinco acertos seguidos, sem derrota ou anulação no meio.', '5 seleções vencedoras consecutivas', 'silver', 'streak', 5),
            self::item('sequencia-de-ouro', 'sequencias', 'Sequência de Ouro', 'Dez acertos seguidos, sem derrota ou anulação no meio.', '10 seleções vencedoras consecutivas', 'gold', 'streak', 10),
            self::item('participacao-temporada', 'temporadas', 'Participação', 'Uma seleção sua foi liquidada em uma temporada já encerrada.', 'Uma seleção liquidada em uma temporada encerrada', 'bronze', 'season_entries', 1),
            self::item('podio-temporada', 'temporadas', 'Top 3', 'Você terminou uma temporada entre os três primeiros, com pontos.', 'Top 3 em uma temporada encerrada, com pontuação', 'silver', 'season_podium', 1),
            self::item('campeao-temporada', 'temporadas', 'Campeão da Temporada', 'Você liderou uma temporada encerrada, com pontos.', 'Primeiro lugar em uma temporada encerrada, com pontuação', 'gold', 'season_titles', 1),
        ];
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_column(self::all(), 'code');
    }

    /**
     * @return array{code: string, category: string, name: string, description: string, criterion: string, tier: string, metric: string, target: int|string}
     */
    private static function item(
        string $code,
        string $category,
        string $name,
        string $description,
        string $criterion,
        string $tier,
        string $metric,
        int|string $target,
    ): array {
        return [
            'code' => $code,
            'category' => $category,
            'name' => $name,
            'description' => $description,
            'criterion' => $criterion,
            'tier' => $tier,
            'metric' => $metric,
            'target' => $target,
        ];
    }
}
