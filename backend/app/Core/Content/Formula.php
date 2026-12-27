<?php

namespace App\Core\Content;

use RuntimeException;

/**
 * 受限公式求值器（给 computed 类型字段用）
 *
 * 为什么不用 eval：字段公式是「管理员在后台填的一串东西」，一旦 eval，
 * 后台就等于有了任意代码执行权；而这类公式只需要四则运算 + 几个数学函数。
 * 这里用递归下降解析，只认：数字、字段名、+ - * / %、括号、函数 ceil/floor/round/abs/min/max/sqrt。
 *
 * 变量从 $vars 取，取不到或不是数字 → 0（宁可算成 0 也不抛错，避免前台因为一条脏数据整页报错）。
 */
class Formula
{
    private const MAX_LEN = 500;

    private const MAX_DEPTH = 24;

    private string $src = '';

    private int $pos = 0;

    private int $depth = 0;

    /** @var array<string,float|int> */
    private array $vars = [];

    /**
     * @param  array<string,mixed>  $vars
     */
    public static function evaluate(string $formula, array $vars = []): float|int
    {
        $f = new self();
        $f->vars = array_map(function ($v) {
            return is_numeric($v) ? $v + 0 : 0;
        }, $vars);
        $f->src = trim($formula);

        if ($f->src === '' || strlen($f->src) > self::MAX_LEN) {
            return 0;
        }

        $value = $f->expr();
        $f->skipSpace();
        if ($f->pos < strlen($f->src)) {
            throw new RuntimeException('公式里有无法识别的内容：' . substr($f->src, $f->pos, 20));
        }

        return self::tidy($value);
    }

    /** 规范化输出：去掉浮点尾巴 */
    public static function tidy(float|int $v): float|int
    {
        if (!is_finite((float) $v)) {
            return 0;
        }
        $r = round((float) $v, 6);
        if (abs($r - round($r)) < 1e-9) {
            return (int) round($r);
        }

        return $r;
    }

    // ---------- 递归下降 ----------

    private function expr(): float
    {
        $this->enter();
        $v = $this->term();
        while (true) {
            $this->skipSpace();
            $ch = $this->peek();
            if ($ch === '+' || $ch === '-') {
                $this->pos++;
                $r = $this->term();
                $v = $ch === '+' ? $v + $r : $v - $r;
            } else {
                break;
            }
        }
        $this->leave();

        return $v;
    }

    private function term(): float
    {
        $v = $this->unary();
        while (true) {
            $this->skipSpace();
            $ch = $this->peek();
            if ($ch === '*' || $ch === '/' || $ch === '%') {
                $this->pos++;
                $r = $this->unary();
                if (($ch === '/' || $ch === '%') && abs($r) < 1e-12) {
                    $v = 0; // 除零给 0，不抛错
                } elseif ($ch === '*') {
                    $v *= $r;
                } elseif ($ch === '/') {
                    $v /= $r;
                } else {
                    $v = fmod($v, $r);
                }
            } else {
                break;
            }
        }

        return $v;
    }

    private function unary(): float
    {
        $this->skipSpace();
        $ch = $this->peek();
        if ($ch === '-') {
            $this->pos++;

            return -$this->unary();
        }
        if ($ch === '+') {
            $this->pos++;

            return $this->unary();
        }

        return $this->atom();
    }

    private function atom(): float
    {
        $this->skipSpace();
        $ch = $this->peek();

        if ($ch === '(') {
            $this->pos++;
            $v = $this->expr();
            $this->skipSpace();
            if ($this->peek() !== ')') {
                throw new RuntimeException('公式括号不匹配');
            }
            $this->pos++;

            return $v;
        }

        if ($ch !== null && ctype_digit($ch)) {
            return $this->number();
        }

        if ($ch !== null && (ctype_alpha($ch) || $ch === '_')) {
            $name = $this->identifier();
            // 函数调用
            $this->skipSpace();
            if ($this->peek() === '(') {
                $this->pos++;
                $args = [];
                $this->skipSpace();
                if ($this->peek() !== ')') {
                    while (true) {
                        $args[] = $this->expr();
                        $this->skipSpace();
                        if ($this->peek() === ',') {
                            $this->pos++;
                            continue;
                        }
                        break;
                    }
                }
                $this->skipSpace();
                if ($this->peek() !== ')') {
                    throw new RuntimeException('函数参数括号不匹配');
                }
                $this->pos++;

                return $this->call($name, $args);
            }

            return (float) ($this->vars[$name] ?? 0);
        }

        throw new RuntimeException('公式在位置 ' . $this->pos . ' 无法解析');
    }

    private function number(): float
    {
        $start = $this->pos;
        $len = strlen($this->src);
        while ($this->pos < $len && (ctype_digit($this->src[$this->pos]) || $this->src[$this->pos] === '.')) {
            $this->pos++;
        }

        return (float) substr($this->src, $start, $this->pos - $start);
    }

    private function identifier(): string
    {
        $start = $this->pos;
        $len = strlen($this->src);
        while ($this->pos < $len && (ctype_alnum($this->src[$this->pos]) || $this->src[$this->pos] === '_')) {
            $this->pos++;
        }

        return substr($this->src, $start, $this->pos - $start);
    }

    /**
     * @param  array<int,float>  $a
     */
    private function call(string $name, array $a): float
    {
        $n = count($a);
        switch (strtolower($name)) {
            case 'ceil':
                return $n >= 1 ? ceil($a[0]) : 0;
            case 'floor':
                return $n >= 1 ? floor($a[0]) : 0;
            case 'round':
                return $n >= 2 ? round($a[0], (int) $a[1]) : ($n === 1 ? round($a[0]) : 0);
            case 'abs':
                return $n >= 1 ? abs($a[0]) : 0;
            case 'min':
                return $n >= 1 ? min($a) : 0;
            case 'max':
                return $n >= 1 ? max($a) : 0;
            case 'sqrt':
                return $n >= 1 ? sqrt(max(0, $a[0])) : 0;
            default:
                throw new RuntimeException('不支持的函数：' . $name);
        }
    }

    private function peek(): ?string
    {
        return $this->pos < strlen($this->src) ? $this->src[$this->pos] : null;
    }

    private function skipSpace(): void
    {
        $len = strlen($this->src);
        while ($this->pos < $len && ctype_space($this->src[$this->pos])) {
            $this->pos++;
        }
    }

    private function enter(): void
    {
        if (++$this->depth > self::MAX_DEPTH) {
            throw new RuntimeException('公式嵌套过深');
        }
    }

    private function leave(): void
    {
        $this->depth--;
    }
}
