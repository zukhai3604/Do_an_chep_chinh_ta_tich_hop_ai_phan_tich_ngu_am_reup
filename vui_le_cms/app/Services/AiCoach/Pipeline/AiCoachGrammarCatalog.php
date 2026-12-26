<?php

namespace App\Services\AiCoach\Pipeline;

class AiCoachGrammarCatalog
{
    
    public static function definitions(): array
    {
        return [
            'present_simple' => [
                'title' => 'Present Simple (Hiện tại đơn)',
                'formula' => "Khẳng định: S + V(s/es) + O\nPhủ định: S + do/does not (don't/doesn't) + V (nguyên mẫu) + O\nNghi vấn: Do/Does + S + V (nguyên mẫu) + O?\nGhi chú: Ngôi he/she/it thêm -s/-es ở động từ.",
                'meaning' => 'Thói quen, sự thật hiển nhiên, lịch trình cố định.',
                'error_note' => 'Bạn hay trượt ở đuôi -s/-es ngôi thứ 3 — nghe kỹ chủ ngữ + động từ.',
            ],
            'third_person_s' => [
                'title' => 'Third Person -s (Ngôi thứ 3 số ít)',
                'formula' => "Công thức: He/She/It + V-s / V-es\nVí dụ đuôi: -s (works), -es (watches), -ies (studies → study + ies)\nPhủ định: He/She/It + does not (doesn't) + V (nguyên mẫu)\nNghi vấn: Does + he/she/it + V (nguyên mẫu)?",
                'meaning' => 'Động từ chia theo chủ ngữ số ít ngôi thứ 3.',
                'error_note' => 'Bạn gõ thiếu -s/-es sau he/she/it — đáp án đúng phải có đuôi ngôi thứ 3.',
            ],
            'plural_noun' => [
                'title' => 'Plural Noun (Danh từ số nhiều)',
                'formula' => "Công thức: N + s / es / ies\nThường gặp: cat → cats, bus → buses, city → cities\nMột số bất quy tắc: child → children, person → people\nPhủ định: not + N (plural) hoặc no + N (plural)",
                'meaning' => 'Chỉ nhiều hơn một người/vật/sự việc.',
                'error_note' => 'Bạn hay bỏ -s/-es cuối danh từ — nghe kỹ số lượng trong câu.',
            ],
            'past_simple' => [
                'title' => 'Past Simple (Quá khứ đơn)',
                'formula' => "Khẳng định: S + V-ed / V2 (bất quy tắc) + O\nPhủ định: S + did not (didn't) + V (nguyên mẫu) + O\nNghi vấn: Did + S + V (nguyên mẫu) + O?\nĐuôi -ed: /t/ (worked), /d/ (lived), /ɪd/ (wanted)",
                'meaning' => 'Hành động đã xảy ra và kết thúc trong quá khứ.',
                'error_note' => 'Nhóm lỗi hay trượt ở đuôi -ed — trong câu này đáp án đúng có đuôi quá khứ.',
            ],
            'past_continuous' => [
                'title' => 'Past Continuous (Quá khứ tiếp diễn)',
                'formula' => "Khẳng định: S + was/were + V-ing + O\nPhủ định: S + was/were + not + V-ing + O\nNghi vấn: Was/Were + S + V-ing + O?\nGhi chú: I/he/she/it + was; you/we/they + were",
                'meaning' => 'Hành động đang diễn ra tại một thời điểm trong quá khứ.',
                'error_note' => 'Bạn hay bỏ was/were hoặc đuôi -ing — nghe cả cụm be + V-ing.',
            ],
            'present_continuous' => [
                'title' => 'Present Continuous (Hiện tại tiếp diễn)',
                'formula' => "Khẳng định: S + am/is/are + V-ing + O\nPhủ định: S + am/is/are + not + V-ing + O\nNghi vấn: Am/Is/Are + S + V-ing + O?\nGhi chú: I + am; he/she/it + is; you/we/they + are",
                'meaning' => 'Hành động đang diễn ra hoặc tình huống tạm thời.',
                'error_note' => 'Bạn hay bỏ đuôi -ing — cấu trúc be + V-ing trong bài này cần nghe cả cụm.',
            ],
            'present_perfect' => [
                'title' => 'Present Perfect (Hiện tại hoàn thành)',
                'formula' => "Khẳng định: S + have/has + V3 (V-ed/V-en) + O\nPhủ định: S + have/has + not + V3 + O\nNghi vấn: Have/Has + S + V3 + O?\nGhi chú: I/you/we/they + have; he/she/it + has",
                'meaning' => 'Quá khứ liên quan tới hiện tại; kinh nghiệm; hành động vừa xảy ra.',
                'error_note' => 'Cấu trúc have/has + V3 xuất hiện ngay tại chỗ bạn trượt — nghe kỹ cả cụm.',
            ],
            'present_perfect_continuous' => [
                'title' => 'Present Perfect Continuous (Hiện tại hoàn thành tiếp diễn)',
                'formula' => "Khẳng định: S + have/has + been + V-ing + O\nPhủ định: S + have/has + not + been + V-ing + O\nNghi vấn: Have/Has + S + been + V-ing + O?",
                'meaning' => 'Nhấn mạnh thời gian/khoảng thời gian hành động kéo dài tới hiện tại.',
                'error_note' => 'Nghe cả khối have/has been + V-ing — đuôi -ing dễ bị nuốt.',
            ],
            'past_perfect' => [
                'title' => 'Past Perfect (Quá khứ hoàn thành)',
                'formula' => "Khẳng định: S + had + V3 + O\nPhủ định: S + had + not (hadn't) + V3 + O\nNghi vấn: Had + S + V3 + O?",
                'meaning' => 'Hành động xảy ra trước một mốc thời gian/một hành động khác trong quá khứ.',
                'error_note' => 'Nghe kỹ had + V3 — had thường nói nhanh, yếu.',
            ],
            'future_simple_will' => [
                'title' => 'Future Simple — Will (Tương lai đơn với will)',
                'formula' => "Khẳng định: S + will + V (nguyên mẫu) + O\nPhủ định: S + will + not (won't) + V + O\nNghi vấn: Will + S + V + O?\nDạng rút gọn: I'll, you'll, he'll, we'll, they'll",
                'meaning' => 'Quyết định tức thì, dự đoán, lời hứa.',
                'error_note' => 'Will + động từ nguyên mẫu — nghe cả khối, đừng bỏ will.',
            ],
            'future_going_to' => [
                'title' => 'Future — Be going to (Tương lai gần / dự định)',
                'formula' => "Khẳng định: S + am/is/are + going to + V + O\nPhủ định: S + am/is/are + not + going to + V + O\nNghi vấn: Am/Is/Are + S + going to + V + O?\nGhi chú: going to thường phát âm /ˈɡənə/ (gonna) khi nói nhanh",
                'meaning' => 'Kế hoạch, dự định trước hoặc dự báo có căn cứ.',
                'error_note' => 'Cụm going to dễ nối âm — nghe cả khối be + going to + V.',
            ],
            'future_continuous' => [
                'title' => 'Future Continuous (Tương lai tiếp diễn)',
                'formula' => "Khẳng định: S + will + be + V-ing + O\nPhủ định: S + will + not + be + V-ing + O\nNghi vấn: Will + S + be + V-ing + O?",
                'meaning' => 'Hành động sẽ đang diễn ra tại một thời điểm trong tương lai.',
                'error_note' => 'Nghe cả will be + V-ing — chú ý đuôi -ing.',
            ],
            'passive_voice' => [
                'title' => 'Passive Voice (Bị động)',
                'formula' => "Khẳng định: S + be (am/is/are/was/were/been) + V3/ed + (by O)\nPhủ định: S + be + not + V3 + O\nNghi vấn: Be + S + V3 + O?\nGhi chú: Nhấn mạnh đối tượng chịu tác động",
                'meaning' => 'Chủ ngữ nhận hành động thay vì thực hiện hành động.',
                'error_note' => 'Nghe kỹ be + V3 — đuôi -ed/-en dễ bị nuốt khi nói nhanh.',
            ],
            'modal_verb' => [
                'title' => 'Modal Verb (Động từ khuyết thiếu)',
                'formula' => "Khẳng định: S + modal (can/could/will/would/should/may/might/must) + V (nguyên mẫu)\nPhủ định: S + modal + not + V\nNghi vấn: Modal + S + V?\nGhi chú: Sau modal KHÔNG thêm -s/-ed/-ing",
                'meaning' => 'Khả năng, lời khuyên, nghĩa vụ, dự đoán, xin phép.',
                'error_note' => 'Modal + động từ nguyên mẫu — nghe cả khối modal + V.',
            ],
            'contraction' => [
                'title' => 'Contraction (Dạng viết tắt)',
                'formula' => "Phổ biến: I'm, you're, he's, she's, it's, we're, they're\nT/aux: don't, doesn't, didn't, won't, can't, shouldn't, haven't, hasn't\nTương lai: I'll, you'll, he'll, we'll, they'll\nGhi chú: Phân biệt it's (it is) vs its (sở hữu); you're vs your",
                'meaning' => 'Hai từ gộp lại, thường nối âm thành một khối khi nghe.',
                'error_note' => "Bạn hay trượt dấu nháy — phân biệt sở hữu (its/your) và dạng rút gọn (it's/you're).",
            ],
            'possessive_s' => [
                'title' => "Possessive 's (Sở hữu cách)",
                'formula' => "Công thức: Danh từ + 's + N\nSố nhiều kết -s: Danh từ s + ' + N (students' books)\nBất quy tắc: children's, men's\nGhi chú: KHÔNG có dấu nháy = tính từ sở hữu (my/your/his/her/its/our/their)",
                'meaning' => 'Chỉ sự sở hữu, thuộc về ai/vật gì.',
                'error_note' => "Phân biệt its (sở hữu) và it's (it is) — hay nhầm khi nghe nhanh.",
            ],
            'gerund_after_verb' => [
                'title' => 'Gerund — V-ing làm tân ngữ (Danh động từ)',
                'formula' => "Công thức: V + V-ing\nĐộng từ hay đi kèm: enjoy, finish, avoid, mind, suggest, keep, consider, practice\nVí dụ: enjoy reading, finish working, avoid eating",
                'meaning' => 'Động từ -ing đóng vai trò danh từ sau một số động từ/giới từ.',
                'error_note' => 'Bạn hay bỏ đuôi -ing sau enjoy/finish/avoid — nghe cả cụm V + V-ing.',
            ],
            'infinitive_to' => [
                'title' => 'Infinitive — to + V (Nguyên mẫu có to)',
                'formula' => "Công thức: V + to + V (nguyên mẫu)\nĐộng từ hay đi kèm: want, need, decide, plan, hope, expect, agree, refuse, learn\nPhủ định: V + not + to + V\nVí dụ: want to go, decide to stay",
                'meaning' => 'Diễn tả mục đích, ý định, quyết định sau một số động từ.',
                'error_note' => 'Nghe cả to + V — to thường nói yếu (/tə/).',
            ],
            'there_is_are' => [
                'title' => 'There is / There are (Cấu trúc tồn tại)',
                'formula' => "Số ít: There is (There's) + N + (place/time)\nSố nhiều: There are (There're) + N + (place/time)\nQuá khứ: There was / There were\nPhủ định: There isn't / There aren't + N",
                'meaning' => 'Nói về sự tồn tại, xuất hiện của người/vật ở đâu đó.',
                'error_note' => 'There is/are nói nhanh — nghe kỹ số ít/số nhiều (is vs are).',
            ],
            'wh_question' => [
                'title' => 'WH-Question (Câu hỏi WH)',
                'formula' => "Công thức: WH-word + trợ động/tobe + S + V + O?\nWH-word: What, Where, When, Why, How, Who, Which\nVí dụ: What do you want? / Where is he?\nGhi chú: Who làm chủ ngữ → không cần trợ động (Who called?)",
                'meaning' => 'Hỏi thông tin cụ thể (cái gì, ở đâu, khi nào, vì sao…).',
                'error_note' => 'Nghe kỹ từ WH đầu câu + trợ động — hay bỏ sót do nói nhanh.',
            ],
            'yes_no_question' => [
                'title' => 'Yes/No Question (Câu hỏi Yes/No)',
                'formula' => "Thì đơn/giản: Do/Does/Did + S + V + O?\nCó tobe: Am/Is/Are/Was/Were + S + V-ing/adj?\nModal: Can/Will/Should + S + V?\nHoàn thành: Have/Has + S + V3?",
                'meaning' => 'Hỏi để nhận câu trả lời yes hoặc no.',
                'error_note' => 'Trợ động đứng đầu câu — nghe kỹ do/does/did/is/are.',
            ],
            'comparative' => [
                'title' => 'Comparative (So sánh hơn)',
                'formula' => "Ngắn (1 âm tiết): adj + -er + than (taller than)\nDài (≥2 âm tiết): more + adj + than (more expensive than)\nBất quy tắc: good → better, bad → worse, far → farther/further\nPhủ định: not + adj-er / not as + adj + as",
                'meaning' => 'So sánh mức độ giữa hai đối tượng.',
                'error_note' => 'Chú ý đuôi -er hoặc more — hay trượt khi nghe nhanh.',
            ],
            'superlative' => [
                'title' => 'Superlative (So sánh nhất)',
                'formula' => "Ngắn: the + adj + -est (the tallest)\nDài: the + most + adj (the most important)\nBất quy tắc: the best, the worst, the farthest\nGhi chú: Luôn có the trước so sánh nhất",
                'meaning' => 'Mức cao nhất/thấp nhất trong một nhóm.',
                'error_note' => 'Nghe kỹ the + adj-est / the most + adj.',
            ],
            'relative_clause' => [
                'title' => 'Relative Clause (Mệnh đề quan hệ)',
                'formula' => "Người: N + who/that + V\nVật: N + which/that + V\nSở hữu: N + whose + N\nGhi chú: who cho người; which cho vật; that dùng được cả hai (không phải lúc nào cũng được bỏ)",
                'meaning' => 'Bổ sung thông tin cho danh từ đứng trước.',
                'error_note' => 'Nghe kỹ who/which/that — đại từ quan hệ dễ nói yếu.',
            ],
            'used_to' => [
                'title' => 'Used to (Thói quen quá khứ)',
                'formula' => "Khẳng định: S + used to + V (nguyên mẫu)\nPhủ định: S + didn't use to + V\nNghi vấn: Did + S + use to + V?\nGhi chú: used to /juːst tuː/ khác be used to + V-ing (quen với)",
                'meaning' => 'Thói quen hoặc trạng thái trong quá khứ, giờ không còn.',
                'error_note' => 'Nghe cả used to + V — used to hay nói nhanh.',
            ],
            'conditional_first' => [
                'title' => 'First Conditional (Câu điều kiện loại 1)',
                'formula' => "Công thức: If + S + V (hiện tại đơn), S + will + V\nPhủ định mệnh đề If: If + S + do not + V, ...\nVí dụ: If it rains, I will stay home.\nGhi chú: Khả năng xảy ra ở tương lai",
                'meaning' => 'Điều kiện có thể xảy ra → kết quả ở tương lai.',
                'error_note' => 'Nghe kỹ If + hiện tại, will + V — hai vế hay nói liền.',
            ],
            'conditional_second' => [
                'title' => 'Second Conditional (Câu điều kiện loại 2)',
                'formula' => "Công thức: If + S + V2/V-ed, S + would + V\nPhủ định: If + S + didn't + V, S + wouldn't + V\nGhi chú: Giả định trái với hiện tại",
                'meaning' => 'Giả định không có thật ở hiện tại.',
                'error_note' => 'If + quá khứ, would + V — nghe cả khối would.',
            ],
            'reported_speech' => [
                'title' => 'Reported Speech (Câu tường thuật)',
                'formula' => "Công thức: S + said/told + (that) + mệnh đề lùi thì\nHiện tại → quá khứ: \"I am tired\" → He said (that) he was tired\nWill → would; can → could; this → that\nGhi chú: said + câu; told + O + câu",
                'meaning' => 'Thu lại lời nói trực tiếp của người khác.',
                'error_note' => 'Chú ý lùi thì — was/were/had thay cho am/is/are/have.',
            ],
            'quantifiers' => [
                'title' => 'Quantifiers (Lượng từ)',
                'formula' => "Đếm được: many, a few, several, some, any, a lot of\nKhông đếm: much, a little, some, any, a lot of\nCả hai: some, any, a lot of, plenty of\nCông thức: quantifier + N (+ of the N)",
                'meaning' => 'Chỉ số lượng/mức độ của danh từ.',
                'error_note' => 'Phân biệt many (đếm được) vs much (không đếm được).',
            ],
            'article' => [
                'title' => 'Articles a / an / the (Mạo từ)',
                'formula' => "a + phụ âm: a book, a university (/juː/)\nan + nguyên âm: an apple, an hour (/aʊ/)\nthe: danh từ xác định, đã nhắc, duy nhất\nKhông mạo từ: danh từ không đếm số nhiều chung (water, information)",
                'meaning' => 'a/an: một (không xác định); the: xác định.',
                'error_note' => 'a/an/the nói rất nhanh — nghe kỹ mạo từ trước danh từ.',
            ],
            'preposition_phrase' => [
                'title' => 'Prepositional Phrase (Cụm giới từ)',
                'formula' => "Công thức: Giới từ + N / V-ing\nThời gian: in/on/at + time\nNơi chốn: in/on/at + place\nHướng: to/into/from + N\nGhi chú: Giới từ thường nói yếu khi nói nhanh",
                'meaning' => 'Chỉ quan hệ thời gian, nơi chốn, hướng, cách thức.',
                'error_note' => 'Giới từ in/on/at/to hay bị nuốt — nghe cả cụm.',
            ],
            'adverb_ly' => [
                'title' => 'Adverb -ly (Trạng từ)',
                'formula' => "Công thức: Adj + -ly → Adv\nVí dụ: quick → quickly, careful → carefully\nBất quy tắc: good → well, fast → fast, hard → hard\nVị trí: trước động từ / sau tobe / đầu câu",
                'meaning' => 'Bổ nghĩa cho động từ, tính từ hoặc cả câu.',
                'error_note' => 'Đuôi -ly dễ nghe nhầm với tính từ — chú ý vị trí trong câu.',
            ],
            'tag_question' => [
                'title' => 'Tag Question (Câu hỏi đuôi)',
                'formula' => "Khẳng định + phủ định: S + V, + trợ động + not + S?\nPhủ định + khẳng định: S + don't/doesn't, + trợ động + S?\nVí dụ: You are tired, aren't you? / He doesn't know, does he?",
                'meaning' => 'Xác nhận hoặc hỏi lại thông tin vừa nói.',
                'error_note' => "Phần đuôi nói rất nhanh — nghe kỹ aren't you / doesn't he.",
            ],
        ];
    }

    public static function composeFormula(string $key, string $focusPoint): string
    {
        return self::composeLearnerFormula($key, $focusPoint);
    }

    public static function composeLearnerFormula(string $key, string $focusPoint): string
    {
        $def = self::definitions()[$key] ?? null;
        if ($def === null) {
            return '';
        }

        $lines = array_values(array_filter(array_map('trim', explode("\n", trim($def['formula'])))));
        $brief = $lines[0] ?? '';
        $brief = preg_replace('/^Công thức:\s*/u', '', $brief) ?? $brief;

        $instance = self::lessonInstance($focusPoint);
        if ($instance !== '') {
            $brief .= "\nTrong bài: {$instance}";
        }

        return trim($brief);
    }

    public static function lessonInstance(string $focusPoint): string
    {
        $focus = trim($focusPoint);
        if ($focus === '') {
            return '';
        }

        $parts = preg_split('/\s+/u', $focus) ?: [];

        return implode(' + ', array_values(array_filter($parts, fn (string $p) => $p !== '')));
    }

    public static function get(string $key): ?array
    {
        return self::definitions()[$key] ?? null;
    }
}
