<?php
namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;

class CustomDietHtml {
    private const TAGS=['p','div','span','br','h1','h2','h3','h4','h5','h6','strong','b','em','i','u','s','ul','ol','li','table','thead','tbody','tfoot','tr','th','td','blockquote','hr','sub','sup','pre','code','caption'];
    private const DROP=['script','style','iframe','object','embed','svg','math','template','form','input','button','textarea','select','link','meta','base','img','video','audio','noscript','head'];
    public static function clean(string $html): string {
        $doc=new DOMDocument('1.0','UTF-8');
        $doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        $body=$doc->getElementsByTagName('body')->item(0);
        if(!$body)return '';
        $out=new DOMDocument('1.0','UTF-8');
        $root=$out->appendChild($out->createElement('div'));
        foreach($body->childNodes as $node) self::copy($node,$root,$out,0);
        $result='';
        foreach($root->childNodes as $node)$result.=$out->saveHTML($node);
        return $result;
    }
    private static function copy(DOMNode $node,DOMNode $parent,DOMDocument $out,int $depth):void {
        if($depth>80)return;
        if($node->nodeType===XML_TEXT_NODE){$parent->appendChild($out->createTextNode($node->nodeValue));return;}
        if(!$node instanceof DOMElement)return;
        $tag=strtolower($node->tagName);
        if(in_array($tag,self::DROP,true))return;
        $target=$parent;
        if(in_array($tag,self::TAGS,true)){
            $target=$parent->appendChild($out->createElement($tag));
            if(in_array($tag,['td','th'],true))foreach(['colspan','rowspan'] as $attr){
                $value=$node->getAttribute($attr);
                if(ctype_digit($value)&&(int)$value>=1&&(int)$value<=20)$target->setAttribute($attr,$value);
            }
            $style=$node->getAttribute('style');
            $safe=[];
            foreach(explode(';',$style) as $rule){
                $parts=explode(':',$rule,2);if(count($parts)!==2)continue;
                [$key,$value]=array_map(fn($v)=>strtolower(trim($v)),$parts);
                if(($key==='text-align'&&in_array($value,['left','center','right','justify'],true))||($key==='font-weight'&&in_array($value,['bold','normal','400','500','600','700'],true))||($key==='font-style'&&in_array($value,['italic','normal'],true))||($key==='text-decoration'&&in_array($value,['underline','line-through'],true)))$safe[]=$key.':'.$value;
            }
            if($safe)$target->setAttribute('style',implode(';',$safe));
        }
        foreach($node->childNodes as $child)self::copy($child,$target,$out,$depth+1);
    }
}